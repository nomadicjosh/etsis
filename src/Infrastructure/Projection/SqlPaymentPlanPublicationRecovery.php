<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Finance\Repository\LedgerControlRepository;
use Domain\Finance\ValueObject\LedgerSchema;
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
use Domain\Tuition\ValueObject\TuitionScheduleId;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;

final readonly class SqlPaymentPlanPublicationRecovery
{
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private TuitionLedger $tuition,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
        private LedgerControlRepository $control,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(EntityId $id, bool $assignment, bool $apply, int $limit): string
    {
        if ($limit < 1 || $limit > 2000) {
            throw new InvalidArgumentException();
        }
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $stream = $assignment
        ? PaymentPlanLedger::stream('assignments', PaymentPlanLedger::assignmentId($id))
        : PaymentPlanLedger::stream('templates', $id);
        $table = $assignment ? 'sis_payment_plan_assignments' : 'sis_payment_plan_templates';
        $rowId = (string) $stream->aggregateId;
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);

        return $this->transactions->run(function () use (
            $id,
            $assignment,
            $apply,
            $window,
            $stream,
            $table,
            $rowId,
            $budget,
        ): string {
            if ($apply) {
                $this->control->lock();
            }
            $before = $this->projection($table, $rowId, $assignment ? $id : null);
            $history = $this->sql->rows('sis_history_streams', [
                'stream_type' => $stream->type, 'aggregate_id' => $rowId,
            ], 1);
            if ($history === []) {
                if ($before !== null) {
                    throw new CorruptHistoryException();
                }
                return 'unrecorded';
            }

            $receipts = [];
            $anchor = $this->evidence->anchor($stream);
            [$eventId, $definition] = $this->replay($stream, $anchor, $budget, $receipts, $assignment ? $id : null);
            $sources = [[$stream, $anchor]];
            $schedule = null;
            if ($assignment) {
                $scheduleStream = new StreamReference(new TuitionScheduleId($id->value), 'tuition_schedule');
                $sources[] = [$scheduleStream, $this->evidence->anchor($scheduleStream)];
                $schedule = $this->tuition->setting('schedules', $id) ?? throw new CorruptHistoryException();
                if ($definition['template_id'] !== null) {
                    $template = PaymentPlanLedger::stream('templates', new EntityId($definition['template_id']));
                    $templateAnchor = $this->evidence->anchor($template);
                    $this->replay($template, $templateAnchor, $budget, $receipts);
                    $sources[] = [$template, $templateAnchor];
                }
            }

            $wanted = [
                'id' => $rowId,
                'version' => (int) $anchor['version'],
                'event_id' => $eventId,
                'source_hash' => LedgerSchema::hash($definition),
            ] + ($assignment ? ['schedule_id' => $id->value] : [
                'name' => $definition['name'], 'currency' => $definition['currency'],
            ]);
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $repair = new SqlProjectionRowRepair($this->sql, $this->evidence);
            $plan = [$table => ['before' => $before, 'wanted' => $wanted]];
            $changed = $repair->changed($plan);
            if ($apply && $changed) {
                $repair->apply($plan);
            }
            $after = $this->projection($table, $rowId, $assignment ? $id : null);
            foreach ($sources as [$source, $expected]) {
                if ($this->evidence->anchor($source) !== $expected) {
                    throw new ConcurrentModificationException();
                }
            }
            $projectionChanged = $apply
            ? $repair->changed([$table => ['before' => $after, 'wanted' => $wanted]])
            : $after !== $before;
            if (
                $projectionChanged ||
                ($assignment && $this->tuition->setting('schedules', $id) !== $schedule) ||
                $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function projection(string $table, string $id, ?EntityId $schedule = null): ?array
    {
        if ($schedule !== null) {
            $route = $this->sql->rows($table, ['schedule_id' => $schedule->value], 1);
            if ($route !== [] && $route[0]['id'] !== $id) {
                throw new CorruptHistoryException();
            }
        }
        return $this->evidence->row($table, $id);
    }

    private function replay(
        StreamReference $stream,
        array $anchor,
        HistoryReadBudget $budget,
        array &$receipts,
        ?EntityId $schedule = null,
    ): array {
        $cursor = null;
        $version = 0;
        do {
            $page = $budget->page($this->history, $stream, $cursor);
            if ($page->throughVersion !== (int) $anchor['version']) {
                throw new ConcurrentModificationException();
            }
            foreach ($page->events as $stored) {
                $payload = $stored->event->payload();
                $definition = $payload['definition'];
                $eventId = (string) $stored->event->eventId();
                $context = $stored->context;
                if (
                    $stored->event->playhead() !== ++$version ||
                    ($schedule !== null && $definition['schedule_id'] !== $schedule->value) ||
                    $context->origin !== 'command' || $context->actor === null ||
                    $context->reason === null || $context->effectiveAt === null ||
                    $context->correlation?->value !== $payload['operation_id'] ||
                    $stored->operation?->value !== $payload['operation_id'] ||
                    $payload['intent'] !== LedgerSchema::hash([$definition, $context->reason])
                ) {
                    throw new CorruptHistoryException();
                }
                SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if ($version < 1 || $version !== (int) $anchor['version']) {
            throw new CorruptHistoryException();
        }
        return [$eventId, $definition];
    }
}
