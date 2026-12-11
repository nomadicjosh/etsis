<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Aid\Service\SapAssessmentLedger;
use Domain\Aid\Service\SapOutcomeLedger;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;

final readonly class SqlSapRecovery
{
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        HistoricalEventStore $history,
        private SapAssessmentLedger $assessments,
        private SapOutcomeLedger $outcomes,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(EntityId $id, bool $outcome, bool $apply, int $limit): string
    {
        if ($limit < 1 || $limit > 2000) {
            throw new InvalidArgumentException();
        }
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($id, $outcome, $apply, $window, $budget): string {
            $ledger = $outcome ? $this->outcomes : $this->assessments;
            $stream = $ledger::stream($id);
            $table = $outcome ? 'sis_sap_outcomes' : 'sis_sap_assessments';
            $before = $this->evidence->row($table, $id->value);
            $head = $this->sql->rows('sis_history_streams', [
                'stream_type' => $stream->type, 'aggregate_id' => $id->value,
            ], 1);
            if ($head === []) {
                if ($before !== null) {
                    throw new CorruptHistoryException();
                }
                return 'unsupported_scope';
            }
            $anchor = $this->evidence->anchor($stream);
            $receipts = [];
            $observe = static function (string $streamId) use (&$receipts): \Closure {
                return static function (StoredEvent $event) use (&$receipts, $streamId): void {
                    if ($event->operation?->value !== $event->event->payload()['operation_id']) {
                        throw new CorruptHistoryException();
                    }
                    SqlProjectionRecoveryEvidence::registerReceipt($receipts, $event, $streamId);
                };
            };
            $record = $ledger->replay($id, $budget, $observe($anchor['id']));
            if (($record['version'] ?? null) !== (int) $anchor['version']) {
                throw new CorruptHistoryException();
            }
            $facts = $outcome ? $record['state']['decision'] : $record['definition'];
            if (!$outcome && $facts['kind'] !== 'student') {
                return 'unsupported_scope';
            }
            $sourceStream = $sourceAnchor = null;
            if ($outcome) {
                $reference = $facts['assessment'];
                $assessment = new EntityId($reference['id']);
                $sourceStream = SapAssessmentLedger::stream($assessment);
                $sourceAnchor = $this->evidence->anchor($sourceStream);
                $history = $this->assessments->replay($assessment, $budget, $observe($sourceAnchor['id']));
                $source = $history['history'][$reference['version'] - 1] ?? null;
                if (
                    ($history['version'] ?? null) !== (int) $sourceAnchor['version'] ||
                    ($source['event_id'] ?? null) !== $reference['event_id'] ||
                    LedgerSchema::hash($source['definition']) !== LedgerSchema::hash($reference['definition'])
                ) {
                    throw new CorruptHistoryException();
                }
            }
            $identity = $this->identity($facts);
            if ($apply) {
                $this->sql->lock('sis_persons', $facts['person_id'], 'id');
                $this->sql->lock('sis_students', $facts['student_id'], 'id');
            }
            if (
                ($before !== null && $before['student_id'] !== $facts['student_id']) ||
                ($before !== null && $outcome && $before['pursuit_id'] !== $facts['pursuit_id'])
            ) {
                throw new CorruptHistoryException();
            }
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $wanted = ['id' => $id->value] + $record['header'];
            $repair = new SqlProjectionRowRepair($this->sql, $this->evidence);
            $plan = [$table => ['before' => $before, 'wanted' => $wanted]];
            $changed = $repair->changed($plan);
            if ($apply && $changed) {
                $repair->apply($plan);
            }
            $after = $this->evidence->row($table, $id->value);
            $stable = $apply ? !$repair->changed([$table => ['before' => $after, 'wanted' => $wanted]])
                : $after === $before;
            if (
                !$stable || $this->identity($facts) !== $identity ||
                $this->evidence->anchor($stream) !== $anchor ||
                ($sourceStream !== null && $this->evidence->anchor($sourceStream) !== $sourceAnchor) ||
                $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function identity(array $facts): array
    {
        $student = $this->evidence->row('sis_students', $facts['student_id']) ?? throw new CorruptHistoryException();
        $pursuit = $this->evidence->row('sis_student_programs', $facts['pursuit_id'])
        ?? throw new CorruptHistoryException();
        $person = $this->evidence->row('sis_persons', $facts['person_id']) ?? throw new CorruptHistoryException();
        $program = $facts['assessment']['definition']['program']['id'] ?? $facts['program']['id'];
        if (
            $student['person_id'] !== $person['id'] || $pursuit['student_id'] !== $student['id'] ||
            $pursuit['program_id'] !== $program
        ) {
            throw new CorruptHistoryException();
        }
        return [$student, $pursuit, $person];
    }
}
