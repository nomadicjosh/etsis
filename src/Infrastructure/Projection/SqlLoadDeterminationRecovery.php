<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use DateTimeImmutable;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\EnrollmentLoadDetermination;
use Domain\Student\Service\LoadDeterminationLedger;
use Domain\Student\ValueObject\LoadDeterminationId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlLoadDeterminationRecovery
{
    private const string TABLE = 'sis_load_determinations';
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private LoadDeterminationLedger $ledger,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(EntityId $id, bool $apply): string
    {
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }

        return $this->transactions->run(function () use ($id, $apply, $window): string {
            $budget = new HistoryReadBudget(maximumEvents: 1, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
            $stream = new StreamReference(new LoadDeterminationId($id->value), 'enrollment_load_determination');
            $before = $this->evidence->row(self::TABLE, $id->value);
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
            $root = EnrollmentLoadDetermination::root($stream->aggregateId);
            $root->accept($stored);
            $expected = $this->ledger->projection(
                $id,
                $root->snapshot() ?? throw new CorruptHistoryException(),
                $stored->context->effectiveAt ?? throw new CorruptHistoryException(),
            );
            foreach (['student_id', 'pursuit_id', 'term_id'] as $route) {
                if ($before !== null && $before[$route] !== $expected[$route]) {
                    throw new CorruptHistoryException();
                }
            }
            if ($apply) {
                $this->sql->lock('sis_students', $expected['student_id'], 'id');
            }
            $binding = $this->binding($expected);
            $receipts = [];
            SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $changed = !$this->matches($before, $expected);
            if ($this->evidence->row(self::TABLE, $id->value) !== $before) {
                throw new ConcurrentModificationException();
            }
            if ($apply && $changed) {
                if ($before === null) {
                    $this->sql->insert(self::TABLE, $expected);
                } elseif (
                    $this->sql->update(self::TABLE, $expected, [
                    'id' => $id->value,
                    'student_id' => $expected['student_id'],
                    'pursuit_id' => $expected['pursuit_id'],
                    'term_id' => $expected['term_id'],
                    ]) !== 1
                ) {
                    throw new ConcurrentModificationException();
                }
            }
            $after = $this->evidence->row(self::TABLE, $id->value);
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
        $term = $this->evidence->row('sis_terms', $route['term_id']) ?? throw new CorruptHistoryException();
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
