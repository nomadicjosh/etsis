<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Closure;
use DateTimeImmutable;
use Domain\DegreeAudit\RecordedDegreeProgress;
use Domain\DegreeAudit\Service\RecordedProgressReader;
use Domain\DegreeAudit\ValueObject\DegreeProgressRecordId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\EnrollmentLoadDetermination;
use Domain\Student\Service\LoadDeterminationLedger;
use Domain\Student\ValueObject\LoadDeterminationId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlRetainedStudentDecisionRecovery
{
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private LoadDeterminationLedger $load,
        private RecordedProgressReader $progress,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function load(EntityId $id, bool $apply): string
    {
        $aggregateId = new LoadDeterminationId($id->value);
        return $this->run(
            $id,
            $apply,
            new StreamReference($aggregateId, 'enrollment_load_determination'),
            'sis_load_determinations',
            ['student_id', 'pursuit_id', 'term_id'],
            function (StoredEvent $stored) use ($id, $aggregateId): array {
                $root = EnrollmentLoadDetermination::root($aggregateId);
                $root->accept($stored);
                return $this->load->projection(
                    $id,
                    $root->snapshot() ?? throw new CorruptHistoryException(),
                    $stored->context->effectiveAt ?? throw new CorruptHistoryException(),
                );
            },
        );
    }

    public function progress(EntityId $id, bool $apply): string
    {
        $aggregateId = new DegreeProgressRecordId($id->value);
        return $this->run(
            $id,
            $apply,
            new StreamReference($aggregateId, 'recorded_degree_progress'),
            'sis_degree_progress_records',
            ['student_id', 'pursuit_id'],
            function (StoredEvent $stored) use ($id, $aggregateId): array {
                $root = RecordedDegreeProgress::root($aggregateId);
                $root->accept($stored);
                return $this->progress->projection(
                    $id,
                    $root->snapshot() ?? throw new CorruptHistoryException(),
                    $stored->context->effectiveAt ?? throw new CorruptHistoryException(),
                );
            },
        );
    }

    /** @param list<string> $route */
    private function run(
        EntityId $id,
        bool $apply,
        StreamReference $stream,
        string $table,
        array $route,
        Closure $project,
    ): string {
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }

        return $this->transactions->run(function () use (
            $id,
            $apply,
            $window,
            $stream,
            $table,
            $route,
            $project,
        ): string {
            $budget = new HistoryReadBudget(maximumEvents: 1, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
            $before = $this->evidence->row($table, $id->value);
            if ($before === null && $this->history->latest($stream) === null) {
                return 'not_found';
            }
            $anchor = $this->evidence->anchor($stream);
            $page = $budget->page($this->history, $stream);
            if (
                (int) $anchor['version'] !== 1 || $page->throughVersion !== 1 ||
                count($page->events) !== 1 || $page->nextCursor !== null
            ) {
                throw new CorruptHistoryException();
            }

            $stored = $page->events[0];
            if ($stored->operation?->value !== $id->value) {
                throw new CorruptHistoryException();
            }
            $expected = $project($stored);
            $criteria = ['id' => $id->value];
            foreach ($route as $field) {
                if ($before !== null && $before[$field] !== $expected[$field]) {
                    throw new CorruptHistoryException();
                }
                $criteria[$field] = $expected[$field];
            }
            if ($apply) {
                $this->sql->lock('sis_students', $expected['student_id'], 'id');
            }
            $binding = $this->binding($expected);
            $receipts = [];
            SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $changed = !$this->matches($before, $expected);
            if ($this->evidence->row($table, $id->value) !== $before) {
                throw new ConcurrentModificationException();
            }
            if ($apply && $changed) {
                if ($before === null) {
                    $this->sql->insert($table, $expected);
                } elseif ($this->sql->update($table, $expected, $criteria) !== 1) {
                    throw new ConcurrentModificationException();
                }
            }
            $after = $this->evidence->row($table, $id->value);
            if (
                ($apply ? !$this->matches($after, $expected) : $after !== $before) ||
                $this->binding($expected) !== $binding ||
                $this->evidence->anchor($stream) !== $anchor ||
                $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $this->maintenance->status()->revision() !== $window->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function binding(array $route): array
    {
        $student = $this->evidence->row('sis_students', $route['student_id']) ?? throw new CorruptHistoryException();
        $pursuit = $this->evidence->row('sis_student_programs', $route['pursuit_id'])
        ?? throw new CorruptHistoryException();
        $term = isset($route['term_id'])
        ? ($this->evidence->row('sis_terms', $route['term_id']) ?? throw new CorruptHistoryException())
        : null;
        $person = $this->evidence->row('sis_persons', $student['person_id']) ?? throw new CorruptHistoryException();
        if ($pursuit['student_id'] !== $student['id']) {
            throw new CorruptHistoryException();
        }
        return [$student, $pursuit, $term, $person];
    }

    private function matches(?array $row, array $expected): bool
    {
        if ($row === null || count($row) !== count($expected)) {
            return false;
        }
        foreach ($expected as $field => $value) {
            $actual = $row[$field];
            if ($field === 'recorded_at') {
                $date = is_string($actual) ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $actual) : false;
                if ($date === false || $date->format('Y-m-d H:i:s') !== $value) {
                    return false;
                }
            } elseif (is_int($value) ? (string) $actual !== (string) $value : $actual !== $value) {
                return false;
            }
        }
        return true;
    }
}
