<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Finance\Repository\LedgerControlRepository;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Payments\Service\PaymentSharingLedger;
use Domain\ServiceFee\Service\ServiceFeeLedger;
use Domain\ServiceFee\ServiceFee;
use Domain\ServiceFee\ValueObject\ServiceFeeId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlServiceFeeRepository;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;

final readonly class SqlFeePaymentRecovery
{
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private PaymentSharingLedger $sharing,
        private LedgerControlRepository $control,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(EntityId $id, bool $checkout, bool $apply, int $limit): string
    {
        if ($limit < 1 || $limit > 2000) {
            throw new InvalidArgumentException();
        }
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $stream = $checkout ? PaymentSharingLedger::stream('checkout', $id) : ServiceFeeLedger::stream($id);
        $table = $checkout ? 'sis_payment_checkouts' : 'sis_service_fees';
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);

        return $this->transactions->run(function () use (
            $id,
            $checkout,
            $apply,
            $window,
            $stream,
            $table,
            $budget,
        ): string {
            if ($apply) {
                $this->control->lock();
            }
            $payment = $checkout ? $this->evidence->row('sis_portal_payments', $id->value) : null;
            if ($apply && $payment !== null) {
                $this->sql->lock('sis_portal_payments', $id->value, 'id');
                if ($this->evidence->row('sis_portal_payments', $id->value) !== $payment) {
                    throw new ConcurrentModificationException();
                }
            }
            $before = $this->evidence->row($table, $id->value);
            $heads = $this->sql->rows('sis_history_streams', [
                'stream_type' => $stream->type, 'aggregate_id' => $id->value,
            ], 1);
            if ($heads === []) {
                if ($before !== null || ($payment['context_event_id'] ?? null) !== null) {
                    throw new CorruptHistoryException();
                }
                return 'unrecorded';
            }
            $anchor = $this->evidence->anchor($stream);
            $receipts = [];
            if ($checkout) {
                $wanted = $this->checkoutRow($id, $stream, $anchor, $payment, $budget, $receipts);
            } else {
                $wanted = $this->feeRow($id, $stream, $anchor, $budget, $receipts);
            }
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $repair = new SqlProjectionRowRepair($this->sql, $this->evidence);
            $plan = [$table => ['before' => $before, 'wanted' => $wanted]];
            $changed = $repair->changed($plan);
            if ($apply && $changed) {
                $repair->apply($plan);
            }
            $after = $this->evidence->row($table, $id->value);
            $projectionChanged = $apply
            ? $repair->changed([$table => ['before' => $after, 'wanted' => $wanted]])
            : $after !== $before;
            if (
                $projectionChanged ||
                ($checkout && $this->evidence->row('sis_portal_payments', $id->value) !== $payment) ||
                $this->evidence->anchor($stream) !== $anchor ||
                $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function feeRow(
        EntityId $id,
        StreamReference $stream,
        array $anchor,
        HistoryReadBudget $budget,
        array &$receipts,
    ): array {
        $root = ServiceFee::root(new ServiceFeeId($id->value));
        $cursor = null;
        do {
            $page = $budget->page($this->history, $stream, $cursor);
            if ($page->throughVersion !== (int) $anchor['version']) {
                throw new ConcurrentModificationException();
            }
            foreach ($page->events as $event) {
                if ($event->operation?->value !== $event->event->payload()['operation_id']) {
                    throw new CorruptHistoryException();
                }
                $root->accept($event);
                SqlProjectionRecoveryEvidence::registerReceipt($receipts, $event, $anchor['id']);
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if ($root->playhead() < 1 || $root->playhead() !== (int) $anchor['version']) {
            throw new CorruptHistoryException();
        }
        return SqlServiceFeeRepository::projection($root);
    }

    private function checkoutRow(
        EntityId $id,
        StreamReference $stream,
        array $anchor,
        ?array $payment,
        HistoryReadBudget $budget,
        array &$receipts,
    ): array {
        if (($payment['purpose'] ?? null) !== 'account' || $payment['fee_id'] !== null) {
            throw new CorruptHistoryException();
        }
        $page = $budget->page($this->history, $stream);
        if (
            (int) $anchor['version'] !== 1 || $page->throughVersion !== 1 ||
            $page->nextCursor !== null || count($page->events) !== 1
        ) {
            throw new CorruptHistoryException();
        }
        $event = $page->events[0];
        $payload = $event->event->payload();
        $definition = $payload['definition'];
        $eventId = (string) $event->event->eventId();
        $context = $event->context;
        if (
            $event->event->playhead() !== 1 || $event->operation?->value !== $payload['operation_id'] ||
            $context->origin !== 'command' || $context->actor?->value !== $definition['owner_id'] ||
            $context->reason === null || $context->effectiveAt === null ||
            $context->correlation?->value !== $payload['operation_id'] ||
            $payload['intent'] !== LedgerSchema::hash([$definition, $context->reason])
        ) {
            throw new CorruptHistoryException();
        }
        $this->sharing->assertCheckoutSource($payment, ['event_id' => $eventId, 'definition' => $definition]);
        SqlProjectionRecoveryEvidence::registerReceipt($receipts, $event, $anchor['id']);
        return [
            'id' => $id->value, 'version' => 1, 'event_id' => $eventId,
            'source_hash' => LedgerSchema::hash($definition),
            'account_id' => $definition['account_id'], 'origin' => $definition['origin'],
        ];
    }
}
