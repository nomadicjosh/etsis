<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Access\Repository\AccessRepository;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Aid\Service\AttendanceBudgetLedger;
use Domain\Aid\Service\TermNeedSources;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;

final readonly class SqlAttendanceBudgetRecovery
{
    private const string TABLE = 'sis_attendance_budgets';
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        HistoricalEventStore $history,
        private AttendanceBudgetLedger $ledger,
        private TermNeedSources $needSources,
        private AccessRepository $roles,
        private AdmissionsRepository $people,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(EntityId $id, bool $student, bool $apply, int $limit): string
    {
        if ($limit < 1 || $limit > 2000) {
            throw new InvalidArgumentException();
        }
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);

        return $this->transactions->run(function () use ($id, $student, $apply, $window, $budget): string {
            if ($apply) {
                $this->roles->lock();
            }
            $before = $this->evidence->row(self::TABLE, $id->value);
            $heads = $this->sql->rows('sis_history_streams', [
                'stream_type' => 'attendance_budget', 'aggregate_id' => $id->value,
            ], 1);
            if ($heads === []) {
                if ($before !== null) {
                    throw new CorruptHistoryException();
                }
                return 'unrecorded';
            }
            $sources = $receipts = [];
            $record = $this->recorded($id, $student ? 'student' : 'preset', $budget, $sources, $receipts);
            $definition = $record['definition'];
            $term = $this->evidence->row('sis_terms', $definition['term']['id']) ?? throw new CorruptHistoryException();
            if ($student && $apply) {
                $this->people->lockPerson(new EntityId($definition['person_id']));
            }
            $identity = $student ? $this->identity($definition) : null;
            $presets = [];
            if ($student) {
                foreach ($record['history'] as $item) {
                    $decision = $item['definition'];
                    if (isset($decision['need_review'])) {
                        $this->needSources->verify($decision['need_review'], $decision, $budget);
                    }
                    $ref = $decision['preset'];
                    $presets[$ref['id']] ??= $this->recorded(
                        new EntityId($ref['id']),
                        'preset',
                        $budget,
                        $sources,
                        $receipts,
                    );
                    $publication = $presets[$ref['id']]['history'][$ref['version'] - 1] ?? null;
                    if (
                        ($publication['event_id'] ?? null) !== $ref['event_id'] ||
                        LedgerSchema::hash($publication['definition']) !== LedgerSchema::hash($ref['definition'])
                    ) {
                        throw new CorruptHistoryException();
                    }
                }
            }

            $last = $record['history'][array_key_last($record['history'])];
            $wanted = ['id' => $id->value] + AttendanceBudgetLedger::header(
                $definition,
                $record['version'],
                $last['event_id'],
            );
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $repair = new SqlProjectionRowRepair($this->sql, $this->evidence);
            $plan = [self::TABLE => ['before' => $before, 'wanted' => $wanted]];
            $changed = $repair->changed($plan);
            if ($apply && $changed) {
                $repair->apply($plan);
            }
            foreach ($sources as [$stream, $anchor]) {
                if ($this->evidence->anchor($stream) !== $anchor) {
                    throw new ConcurrentModificationException();
                }
            }
            $after = $this->evidence->row(self::TABLE, $id->value);
            $projectionChanged = $apply
            ? $repair->changed([self::TABLE => ['before' => $after, 'wanted' => $wanted]])
            : $after !== $before;
            if (
                $projectionChanged ||
                ($student && $this->identity($definition) !== $identity) ||
                $this->evidence->row('sis_terms', $definition['term']['id']) !== $term ||
                $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function recorded(
        EntityId $id,
        string $kind,
        HistoryReadBudget $budget,
        array &$sources,
        array &$receipts,
    ): array {
        $stream = $this->ledger->stream($id);
        $sources[] = [$stream, $anchor = $this->evidence->anchor($stream)];
        $record = $this->ledger->recorded($id, $budget);
        if (($record['definition']['kind'] ?? null) !== $kind || $record['version'] !== (int) $anchor['version']) {
            throw new CorruptHistoryException();
        }
        foreach ($record['history'] as $item) {
            if (isset($receipts[$item['operation_id']])) {
                throw new CorruptHistoryException();
            }
            $receipts[$item['operation_id']] = ['stream' => $anchor['id'], 'count' => 1];
        }
        return $record;
    }

    private function identity(array $definition): array
    {
        $account = $this->evidence->row('sis_student_accounts', $definition['account_id']);
        $student = $this->evidence->row('sis_students', $definition['student_id']);
        $person = $this->evidence->row('sis_persons', $definition['person_id']);
        if (
            ($account['student_id'] ?? null) !== $definition['student_id'] ||
            $account['term_id'] !== $definition['term']['id'] || $account['currency'] !== $definition['currency'] ||
            ($student['person_id'] ?? null) !== $definition['person_id'] || $person === null
        ) {
            throw new CorruptHistoryException();
        }
        return [$account, $student, $person];
    }
}
