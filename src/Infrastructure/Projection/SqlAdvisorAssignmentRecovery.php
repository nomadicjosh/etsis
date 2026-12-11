<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Advising\AdvisorHistory;
use Domain\Advising\Repository\AdvisorRepository;
use Domain\Advising\ValueObject\AdvisorHistoryId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlAdvisorAssignmentRecovery
{
    private const string TABLE = 'sis_student_advisors';
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private AdvisorRepository $advisors,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(EntityId $pursuit, bool $apply, int $limit): string
    {
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($pursuit, $apply, $window, $budget): string {
            $binding = $this->binding($pursuit);
            if ($binding === null) {
                return 'not_found';
            }
            $student = new EntityId($binding[0]['student_id']);
            if ($apply) {
                $this->sql->lock('sis_students', $student->value, 'id');
            }
            $before = $this->rows($pursuit);
            $scope = new AdvisorHistoryId($pursuit->value);
            $stream = new StreamReference($scope, 'student_advisors');
            if ($before === [] && $this->history->latest($stream) === null) {
                return 'unrecorded';
            }
            $anchor = $this->evidence->anchor($stream);
            $root = AdvisorHistory::root($scope);
            $recordedIds = [];
            $receipts = [];
            $cursor = null;
            do {
                $page = $budget->page($this->history, $stream, $cursor);
                if ($page->throughVersion !== (int) $anchor['version']) {
                    throw new ConcurrentModificationException();
                }
                foreach ($page->events as $stored) {
                    $budget->checkTime();
                    $root->accept($stored);
                    if (
                        $stored->event->payload()['student_id'] !== $student->value ||
                        $stored->operation?->value !== $root->operation()
                    ) {
                        throw new CorruptHistoryException();
                    }
                    foreach ($root->rows() as $row) {
                        $recordedIds[$row['id']] = true;
                    }
                    SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
                }
                $cursor = $page->nextCursor;
            } while ($cursor !== null);
            if ($root->playhead() < 1 || $root->playhead() !== (int) $anchor['version']) {
                throw new CorruptHistoryException();
            }
            foreach ($before as $row) {
                if (!isset($recordedIds[$row['id']]) || $row['student_id'] !== $student->value) {
                    throw new CorruptHistoryException();
                }
            }
            $expected = [];
            foreach ($root->rows() as $row) {
                $existing = $this->evidence->row(self::TABLE, $row['id']);
                if (
                    $existing !== null && ($existing['pursuit_id'] !== $pursuit->value ||
                    $existing['student_id'] !== $student->value)
                ) {
                    throw new CorruptHistoryException();
                }
                $expected[] = $row + ['student_id' => $student->value, 'pursuit_id' => $pursuit->value];
            }
            $expected = $this->canonical($expected);
            $people = $this->people($binding[1]['person_id'], $expected);
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $changed = $expected !== $before;
            if ($this->rows($pursuit) !== $before || $this->binding($pursuit) !== $binding) {
                throw new ConcurrentModificationException();
            }
            if ($apply && $changed) {
                $this->advisors->project($student, $pursuit, $root->rows());
            }
            if (
                $this->rows($pursuit) !== ($apply ? $expected : $before) ||
                ($apply && $this->advisors->rows($pursuit) !== $root->rows()) ||
                $this->binding($pursuit) !== $binding ||
                $this->people($binding[1]['person_id'], $expected) !== $people ||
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

    private function binding(EntityId $pursuit): ?array
    {
        $assignment = $this->evidence->row('sis_student_programs', $pursuit->value);
        if ($assignment === null) {
            return null;
        }
        return [
            $assignment,
            $this->evidence->row('sis_students', $assignment['student_id']) ?? throw new CorruptHistoryException(),
        ];
    }

    private function person(string $id): array
    {
        return $this->sql->fetch('SELECT id, owner_user_id FROM sis_persons WHERE id = ?', [$id], 1)[0]
        ?? throw new CorruptHistoryException();
    }

    private function people(string $studentPerson, array $rows): array
    {
        $people = [$studentPerson => $this->person($studentPerson)];
        foreach ($rows as $row) {
            $id = $row['advisor_person_id'];
            if ($id === $studentPerson) {
                throw new CorruptHistoryException();
            }
            $people[$id] ??= $this->person($id);
        }
        return $people;
    }

    private function rows(EntityId $pursuit): array
    {
        $rows = $this->sql->rows(self::TABLE, ['pursuit_id' => $pursuit->value], 51);
        if (count($rows) > 50) {
            throw new HistoryReadLimitException();
        }
        return $this->canonical($rows);
    }

    private function canonical(array $rows): array
    {
        usort($rows, static fn (array $a, array $b): int => strcmp($a['id'], $b['id']));
        foreach ($rows as &$row) {
            ksort($row);
        }
        return $rows;
    }
}
