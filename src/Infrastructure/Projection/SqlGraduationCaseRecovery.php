<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Gradebook\ValueObject\PublishedGradeId;
use Domain\Graduation\GraduationCase;
use Domain\Graduation\Service\GraduationReader;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Event\StudentProgramStatusWasChanged;
use Domain\Student\Repository\StudentRecordRepository;
use Domain\Student\Service\StudentProgramStatusLedger;
use Domain\Student\ValueObject\StudentProgramStatusId;
use Infrastructure\EventSourcing\ProtectedEventCodec;
use Infrastructure\Persistence\Repository\SqlGraduationRepository;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlGraduationCaseRecovery
{
    private const string CASES = 'sis_graduation_cases';
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private StudentRecordRepository $students,
        private StudentProgramStatusLedger $statuses,
        private SqlGraduationReportProjection $reports,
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
            $student = new EntityId($binding[0]['student_id']);
            $person = $binding[1]['person_id'];
            if ($apply) {
                $this->students->lock($student);
            }
            $case = $this->evidence->row(self::CASES, $pursuit->value);
            $report = $this->reports->current($pursuit);
            $stream = GraduationReader::stream($pursuit);
            if ($case === null && $report === null && $this->history->latest($stream) === null) {
                return 'unrecorded';
            }
            if (
                ($case !== null && $case['student_id'] !== $student->value) ||
                ($report !== null && ($report['student_id'] !== $student->value || $report['person_id'] !== $person))
            ) {
                throw new CorruptHistoryException();
            }

            $anchor = $this->evidence->anchor($stream);
            $root = GraduationCase::root($stream->aggregateId);
            $receipts = $closures = [];
            $cursor = null;
            do {
                $page = $budget->page($this->history, $stream, $cursor);
                if ($page->throughVersion !== (int) $anchor['version']) {
                    throw new ConcurrentModificationException();
                }
                foreach ($page->events as $stored) {
                    $budget->checkTime();
                    $root->accept($stored);
                    $payload = $stored->event->payload();
                    $operation = $stored->operation;
                    if ($operation === null || $operation->value !== $payload['decision_id']) {
                        throw new CorruptHistoryException();
                    }
                    if ($payload['action'] === 'confer') {
                        $closure = PublishedGradeId::forVersion($operation, 'graduation.close');
                        $closures[$closure->value] = $operation->value;
                    }
                    SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
                }
                $cursor = $page->nextCursor;
            } while ($cursor !== null);
            $state = $root->state();
            if (
                $root->playhead() !== (int) $anchor['version'] ||
                $state['student_id'] !== $student->value || $state['person_id'] !== $person
            ) {
                throw new CorruptHistoryException();
            }

            $statusStream = new StreamReference(new StudentProgramStatusId($pursuit->value), 'student_program_status');
            $closureAnchor = $closures === [] ? null
                : $this->verifyClosures($statusStream, $pursuit, $closures, $receipts, $budget);
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $expected = SqlGraduationRepository::projection($root);
            $plain = SqlGraduationReportProjection::fromRoot($root, $anchor['head_hash']);
            $caseChanged = !$this->matchesCase($case, $expected);
            $reportChanged = !$this->matchesReport($report, $plain);
            if (
                $this->binding($pursuit) !== $binding ||
                $this->evidence->row(self::CASES, $pursuit->value) !== $case ||
                $this->reports->current($pursuit) !== $report
            ) {
                throw new ConcurrentModificationException();
            }
            if ($apply && $caseChanged) {
                if ($case === null) {
                    $this->sql->insert(self::CASES, $expected);
                } elseif (
                    $this->sql->update(self::CASES, $expected, [
                    'id' => $pursuit->value, 'student_id' => $student->value, 'version' => $case['version'],
                    ]) !== 1
                ) {
                    throw new ConcurrentModificationException();
                }
            }
            if ($apply && $reportChanged) {
                $this->reports->replace($plain, $report);
            }
            $after = $this->evidence->row(self::CASES, $pursuit->value);
            $reportAfter = $this->reports->current($pursuit);
            if (
                ($apply ? !$this->matchesCase($after, $expected) : $after !== $case) ||
                ($apply ? !$this->matchesReport($reportAfter, $plain) : $reportAfter !== $report) ||
                $this->binding($pursuit) !== $binding ||
                $this->evidence->anchor($stream) !== $anchor ||
                ($closureAnchor !== null && $this->evidence->anchor($statusStream) !== $closureAnchor) ||
                $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            return $caseChanged || $reportChanged ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function binding(EntityId $pursuit): array
    {
        $assignment = $this->evidence->row('sis_student_programs', $pursuit->value)
        ?? throw new CorruptHistoryException();
        $student = $this->evidence->row('sis_students', $assignment['student_id'])
        ?? throw new CorruptHistoryException();
        $person = $this->sql->fetch(
            'SELECT id, owner_user_id FROM sis_persons WHERE id = ?',
            [$student['person_id']],
            1,
        )[0] ?? throw new CorruptHistoryException();
        return [$assignment, $student, $person];
    }

    private function verifyClosures(
        StreamReference $stream,
        EntityId $pursuit,
        array $closures,
        array &$receipts,
        HistoryReadBudget $budget,
    ): array {
        $assignment = $this->students->assignment($pursuit);
        $anchor = $this->evidence->anchor($stream);
        $version = $this->statuses->verify(
            $assignment,
            $budget,
            static function (StoredEvent $stored) use (&$closures, &$receipts, $anchor): void {
                SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
                $operation = $stored->operation?->value;
                if (!isset($closures[$operation])) {
                    return;
                }
                if (
                    !$stored->event instanceof StudentProgramStatusWasChanged ||
                    $stored->event->payload()['status'] !== 'closed' ||
                    $stored->context->correlation?->value !== $closures[$operation]
                ) {
                    throw new CorruptHistoryException();
                }
                unset($closures[$operation]);
            },
        );
        if ($assignment->status !== 'closed' || $version !== (int) $anchor['version'] || $closures !== []) {
            throw new CorruptHistoryException();
        }
        return $anchor;
    }

    private function matchesCase(?array $actual, array $expected): bool
    {
        if ($actual === null) {
            return false;
        }
        foreach (['version', 'eligible'] as $key) {
            $actual[$key] = (int) $actual[$key];
        }
        ksort($actual);
        ksort($expected);
        return $actual === $expected;
    }

    private function matchesReport(?array $report, array $expected): bool
    {
        try {
            return $report !== null &&
            ProtectedEventCodec::canonical($this->reports->verified($report)) ===
            ProtectedEventCodec::canonical($expected);
        } catch (CorruptHistoryException) {
            return false;
        }
    }
}
