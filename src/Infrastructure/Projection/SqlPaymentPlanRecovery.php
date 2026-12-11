<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Gradebook\ValueObject\PublishedGradeId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Domain\Tuition\Service\PaymentPlanLedger;
use Domain\Tuition\Service\TuitionLedger;
use Domain\Tuition\ValueObject\TuitionBillId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlPaymentPlanRecovery
{
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private TuitionLedger $tuition,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(EntityId $account, bool $apply, int $limit): string
    {
        if ($limit < 1 || $limit > 2000) {
            throw new \InvalidArgumentException();
        }
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($account, $apply, $window, $budget): string {
            $identity = $this->identity($account);
            [$accountRow, $student, $person] = $identity;
            if ($apply) {
                $this->sql->lock('sis_persons', $person['id'], 'id');
                $this->sql->lock('sis_students', $student['id'], 'id');
            }
            $bill = TuitionLedger::billId(new EntityId($student['id']), new EntityId($accountRow['term_id']));
            $streams = [
                'sis_account_payment_plans' => PaymentPlanLedger::stream('plans', $account),
                'sis_payment_plan_requests' => PaymentPlanLedger::stream('requests', $account),
            ];
            $anchors = $receipts = $plan = $activations = [];
            foreach ($streams as $table => $stream) {
                $before = $this->evidence->row($table, $account->value);
                $anchors[$table] = $anchor = $this->anchor($stream);
                if ($anchor === null) {
                    if ($before !== null) {
                        throw new CorruptHistoryException();
                    }
                    continue;
                }
                if ($before !== null && $before['bill_id'] !== $bill->value) {
                    throw new CorruptHistoryException();
                }
                $wanted = $this->replay($stream, $anchor, $account, $bill, $budget, $receipts, $activations);
                $plan[$table] = ['before' => $before, 'wanted' => $wanted];
            }
            if ($plan === []) {
                return 'unrecorded';
            }
            $billStream = new StreamReference(new TuitionBillId($bill->value), 'tuition_bill');
            $billHead = $this->evidence->anchor($billStream);
            $billRow = $this->evidence->row('sis_tuition_bills', $bill->value);
            $root = $this->tuition->bill($bill, $budget);
            if (
                $root->playhead() !== (int) $billHead['version'] ||
                ($billRow['currency'] ?? null) !== $accountRow['currency']
            ) {
                throw new CorruptHistoryException();
            }
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $repair = new SqlProjectionRowRepair($this->sql, $this->evidence);
            $changed = $repair->changed($plan);
            if ($apply && $changed) {
                $repair->apply($plan);
            }
            foreach ($streams as $table => $stream) {
                $after = $this->evidence->row($table, $account->value);
                $item = $plan[$table] ?? null;
                if (
                    ($item === null && $after !== null) ||
                    ($item !== null && ($apply
                        ? $repair->changed([$table => ['before' => $after, 'wanted' => $item['wanted']]])
                        : $after !== $item['before'])) ||
                    $this->anchor($stream) !== $anchors[$table]
                ) {
                    throw new ConcurrentModificationException();
                }
            }
            if (
                $this->identity($account) !== $identity ||
                $this->evidence->anchor($billStream) !== $billHead ||
                $this->evidence->row('sis_tuition_bills', $bill->value) !== $billRow ||
                $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function replay(
        StreamReference $stream,
        array $anchor,
        EntityId $account,
        EntityId $bill,
        HistoryReadBudget $budget,
        array &$receipts,
        array &$activations,
    ): array {
        $cursor = $previous = null;
        $version = 0;
        do {
            $page = $budget->page($this->history, $stream, $cursor);
            if ($page->throughVersion !== (int) $anchor['version']) {
                throw new ConcurrentModificationException();
            }
            foreach ($page->events as $stored) {
                $p = $stored->event->payload();
                $d = $p['definition'];
                $eventId = (string) $stored->event->eventId();
                if (
                    $stored->event->playhead() !== ++$version ||
                    $d['account_id'] !== $account->value || $d['bill_id'] !== $bill->value ||
                    $stored->context->origin !== 'command' || $stored->context->actor === null ||
                    $stored->context->reason === null || $stored->context->effectiveAt === null ||
                    $stored->context->correlation?->value !== $p['operation_id'] ||
                    $stored->operation?->value !== $p['operation_id'] ||
                    $p['intent'] !== LedgerSchema::hash([$d, $stored->context->reason])
                ) {
                    throw new CorruptHistoryException();
                }
                if ($stream->type === 'account_payment_plan') {
                    if ($d['supersedes'] !== $previous) {
                        throw new CorruptHistoryException();
                    }
                    if ($d['status'] === 'active') {
                        $activations[$eventId] = PublishedGradeId::forVersion(
                            new EntityId($p['operation_id']),
                            'payment-plan-request-acceptance',
                        )->value;
                    }
                } elseif (
                    $d['status'] === 'accepted' &&
                    ($activations[$d['plan_event_id']] ?? null) !== $p['operation_id']
                ) {
                    throw new CorruptHistoryException();
                }
                $previous = $eventId;
                SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if ($version < 1 || $version !== (int) $anchor['version']) {
            throw new CorruptHistoryException();
        }
        return ['id' => $account->value, 'bill_id' => $bill->value, 'status' => $d['status'],
            'event_id' => $eventId, 'version' => $version, 'source_hash' => LedgerSchema::hash($d)];
    }

    private function anchor(StreamReference $stream): ?array
    {
        $rows = $this->sql->rows('sis_history_streams', [
            'stream_type' => $stream->type, 'aggregate_id' => (string) $stream->aggregateId,
        ], 1);
        return $rows === [] ? null : $this->evidence->anchor($stream);
    }

    private function identity(EntityId $account): array
    {
        $row = $this->evidence->row('sis_student_accounts', $account->value) ?? throw new CorruptHistoryException();
        $student = $this->evidence->row('sis_students', $row['student_id']) ?? throw new CorruptHistoryException();
        $person = $this->evidence->row('sis_persons', $student['person_id']) ?? throw new CorruptHistoryException();
        return [$row, $student, $person];
    }
}
