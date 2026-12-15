<?php

declare(strict_types=1);

namespace Domain\Gradebook\Service;

use DateTimeImmutable;
use Domain\AcademicRecord\Service\InstitutionalCreditLedger;
use Domain\Audit\Repository\AuditTrail;
use Domain\Gradebook\Repository\GradebookRepository;
use Domain\Gradebook\ValueObject\AssignmentPoints;
use Domain\Registration\Repository\RegistrationRepository;
use Domain\Registration\Service\EnrollmentLedger;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\ValueObject\EntityId;

/** Restricted working records. Never apply today's assignment settings to a removed enrollment. */
final readonly class ClosedAttemptMarks
{
    private const int PAGE = 25;
    private const array KINDS = ['scores', 'attendance', 'unassigned_scores', 'unassigned_attendance'];
    private const array DUTIES = [
        'sis:student:read',
        'sis:registration:manage',
        'sis:gradebook:manage',
        'sis:gradebook:closed',
    ];

    public function __construct(
        private GradebookRepository $marks,
        private RegistrationRepository $registration,
        private EnrollmentLedger $enrollments,
        private InstitutionalCreditLedger $credits,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
    ) {
    }

    /** @return array<string,mixed> */
    public function page(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        string $kind,
        ?EntityId $after = null,
        ?EntityId $mark = null,
        ?int $withdrawalSequence = null,
    ): array {
        $actor = $this->authorize();
        if ($after !== null && $mark !== null) {
            throw new RecordNotFoundException();
        }
        if (!in_array($kind, self::KINDS, true)) {
            throw new RecordNotFoundException();
        }
        return $this->transactions->run(function () use (
            $student,
            $section,
            $enrollment,
            $kind,
            $after,
            $mark,
            $withdrawalSequence,
            $actor,
        ): array {
            $unassigned = str_starts_with($kind, 'unassigned_');
            if ($withdrawalSequence === null) {
                $this->verifyRemoval($student, $section, $enrollment, $actor);
            } elseif ($unassigned) {
                throw new RecordNotFoundException();
            } else {
                $this->lockForReview($student, $section, $actor);
                $this->verifyWithdrawal($student, $section, $enrollment, $withdrawalSequence, new HistoryReadBudget());
            }
            $scores = str_ends_with($kind, 'scores');
            $limit = $mark === null ? self::PAGE + 2 : 2;
            $rows = $unassigned
                ? $this->marks->unassignedMarks($student, $section, $scores, $limit, $after, $mark)
                : $this->marks->retainedMarks($enrollment, $scores, $limit, $after, $mark);
            if ($after !== null && ($rows[0]['id'] ?? null) !== $after->value) {
                throw new RecordNotFoundException();
            }
            if ($mark !== null && (count($rows) > 1 || ($rows !== [] && $rows[0]['id'] !== $mark->value))) {
                throw new CorruptHistoryException();
            }
            $items = [];
            foreach ($rows as $row) {
                if ($row['student_id'] !== $student->value || $row['section_id'] !== $section->value) {
                    throw new CorruptHistoryException();
                }
                $items[] = $this->mark($row, $scores);
            }
            if ($after !== null) {
                array_shift($items);
            }
            $action = $unassigned ? $kind : ($withdrawalSequence === null ? 'removed_' : 'withdrawn_') . $kind;
            $suffix = $mark === null ? '_read' : '_lookup';
            $this->audit->record($actor, 'gradebook.' . $action . $suffix, $enrollment);
            $this->authorize($actor);
            return [
                'student_id' => $student->value,
                'section_id' => $section->value,
                'enrollment_id' => $unassigned ? null : $enrollment->value,
                'review_enrollment_id' => $enrollment->value,
                'kind' => $kind,
                ...($withdrawalSequence === null ? [] : ['withdrawal_sequence' => $withdrawalSequence]),
                ...($mark === null ? [] : ['mark_id' => $mark->value]),
                'items' => array_slice($items, 0, self::PAGE),
                'next_after' => count($items) > self::PAGE ? $items[self::PAGE - 1]['id'] : null,
            ];
        });
    }

    private function lockForReview(EntityId $student, EntityId $section, EntityId $actor): void
    {
        $this->registration->lockStudent($student);
        $this->registration->lockSection($section);
        $this->authorize($actor);
    }

    private function verifyWithdrawal(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        int $sequence,
        HistoryReadBudget $budget,
    ): void {
        $current = $this->registration->enrollment($student, $section);
        if ($current?->id->value !== $enrollment->value || $current->status->value !== 'W') {
            throw new RecordNotFoundException();
        }
        $history = $this->enrollments->summary($enrollment, $budget);
        $last = $history['items'][array_key_last($history['items'])] ?? null;
        if (
            $history['earlier_history_unknown'] || $history['student_id'] !== $student->value
            || $history['section_id'] !== $section->value || $history['status'] !== 'W'
            || ($last['action'] ?? null) !== 'late_drop' || $last['section_sequence'] !== $sequence
        ) {
            throw new RecordNotFoundException();
        }
        $closure = $this->enrollments->withdrawalAtSequence($enrollment, $sequence, $budget);
        $this->credits->verifyWithdrawal($current, $closure, $budget);
    }

    private function verifyRemoval(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        EntityId $actor,
    ): HistoryReadBudget {
        $this->lockForReview($student, $section, $actor);
        $budget = new HistoryReadBudget();
        $this->verifyRemovedAttempt($student, $section, $enrollment, $budget);
        return $budget;
    }

    private function verifyRemovedAttempt(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        HistoryReadBudget $budget,
    ): void {
        [$credit, $root, $facts] = $this->credits->decisionRecord($student, $section, $enrollment, true, $budget);
        if (
            $facts['status'] !== 'D' || ($root->credit()['status'] ?? null) !== 'D'
            || $root->registrationTermId() === null
        ) {
            throw new RecordNotFoundException();
        }
        $closure = $this->enrollments->earlyRemoval(
            $enrollment,
            $student,
            $section,
            new EntityId($root->registrationTermId()),
            $budget,
        );
        $this->credits->verifyEarlyRemoval($credit, $root, $closure, $budget);
    }

    /** Compare working values only. A matching assignment or date cannot identify an earlier enrollment.
     * @return array<string, mixed>
     */
    public function compare(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        string $kind,
        EntityId $mark,
        int $version,
        ?EntityId $current = null,
        ?EntityId $otherRemoved = null,
        ?int $withdrawalSequence = null,
    ): array {
        $actor = $this->authorize();
        if (!in_array($kind, self::KINDS, true)) {
            throw new RecordNotFoundException();
        }
        return $this->transactions->run(function () use (
            $student,
            $section,
            $enrollment,
            $kind,
            $mark,
            $version,
            $current,
            $otherRemoved,
            $withdrawalSequence,
            $actor,
        ): array {
            $budget = $this->verifyRemoval($student, $section, $enrollment, $actor);
            $unassigned = str_starts_with($kind, 'unassigned_');
            $scores = str_ends_with($kind, 'scores');
            if (!$unassigned && $otherRemoved === null && $current === null) {
                throw new ConcurrentModificationException('Choose another enrollment to compare.');
            }
            $rows = $unassigned
                ? $this->marks->unassignedMarks($student, $section, $scores, 2, mark: $mark)
                : $this->marks->retainedMarks($enrollment, $scores, 2, mark: $mark);
            if ($rows === []) {
                throw new ConcurrentModificationException('The earlier mark is unavailable.');
            }
            if (
                count($rows) !== 1 || $rows[0]['id'] !== $mark->value
                || $rows[0]['student_id'] !== $student->value || $rows[0]['section_id'] !== $section->value
            ) {
                throw new CorruptHistoryException();
            }
            $source = $this->mark($rows[0], $scores);
            if ($source['version'] !== $version) {
                throw new ConcurrentModificationException('The earlier mark changed.');
            }
            if ($otherRemoved !== null) {
                if (in_array($otherRemoved->value, [$enrollment->value, $current?->value], true)) {
                    throw new ConcurrentModificationException('Choose distinct enrollment references.');
                }
                $this->verifyRemovedAttempt($student, $section, $otherRemoved, $budget);
            }
            if ($withdrawalSequence !== null) {
                if ($current === null || $current->value === $enrollment->value) {
                    throw new ConcurrentModificationException('Choose the withdrawn enrollment.');
                }
                $this->verifyWithdrawal($student, $section, $current, $withdrawalSequence, $budget);
            } elseif ($current !== null) {
                $active = $this->registration->enrollment($student, $section);
                if (
                    $active === null || !$active->status->isEnrolled() || $current->value !== $active->id->value
                    || $current->value === $enrollment->value
                ) {
                    throw new ConcurrentModificationException('Check the current enrollment reference.');
                }
                $verified = $this->enrollments->evaluationFacts($current, $student, $budget);
                if (
                    $verified['earlier_history_unknown'] || $verified['facts']['section_id'] !== $section->value
                    || $verified['facts']['status'] !== $active->status->value
                    || $verified['facts']['term_id'] !== $active->termId->value
                ) {
                    throw new ConcurrentModificationException('The current attempt could not be verified.');
                }
            }
            $field = $scores ? 'assignment_id' : 'held_on';
            $read = function (EntityId $attempt) use ($scores, $field, $source, $student, $section): ?array {
                $row = $this->marks->matchingMark($attempt, $scores, $source[$field]);
                if ($row === null) {
                    return null;
                }
                if (
                    $row['student_id'] !== $student->value || $row['section_id'] !== $section->value
                    || $row[$field] !== $source[$field]
                ) {
                    throw new CorruptHistoryException();
                }
                return ['enrollment_id' => $attempt->value] + $this->mark($row, $scores);
            };
            $result = [
                'student_id' => $student->value,
                'section_id' => $section->value,
                'review_enrollment_id' => $enrollment->value,
                'current_enrollment_id' => $current?->value,
                ...($withdrawalSequence === null ? [] : ['withdrawal_sequence' => $withdrawalSequence]),
                'other_removed_enrollment_id' => $otherRemoved?->value,
                'kind' => $kind,
                'unassigned' => $unassigned ? $source : null,
                'removed' => $read($enrollment),
                'other_removed' => $otherRemoved === null ? null : $read($otherRemoved),
                'current' => $current === null ? null : $read($current),
            ];
            if (!$unassigned && $result['removed'] !== ['enrollment_id' => $enrollment->value] + $source) {
                throw new CorruptHistoryException();
            }
            $action = $unassigned ? $kind : 'removed_' . $kind;
            $this->audit->record($actor, 'gradebook.' . $action . '_compared', $enrollment);
            if ($otherRemoved !== null) {
                $this->audit->record($actor, 'gradebook.removed_mark_compared', $otherRemoved);
            }
            if ($current !== null) {
                $action = $withdrawalSequence === null ? 'current_mark_compared' : 'withdrawn_mark_compared';
                $this->audit->record($actor, 'gradebook.' . $action, $current);
            }
            $this->authorize($actor);
            return $result;
        });
    }

    private function authorize(?EntityId $actor = null): EntityId
    {
        $actor ??= $this->access->authenticatedUserId();
        foreach (self::DUTIES as $duty) {
            if ($this->access->requirePermission($duty)->value !== $actor->value) {
                throw new AccessDeniedException();
            }
        }
        return $actor;
    }

    private function number(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || (string) (int) $value !== (string) $value || $value < 0) {
            throw new CorruptHistoryException();
        }
        return (int) $value;
    }

    /** @return array<string,mixed> */
    private function mark(array $row, bool $scores): array
    {
        $item = ['id' => new EntityId($row['id'])->value, 'version' => $this->number($row['version'])];
        if ($item['version'] < 1) {
            throw new CorruptHistoryException();
        }
        if ($scores) {
            $earned = $row['earned_hundredths'] === null ? null : $this->number($row['earned_hundredths']);
            if (
                $earned > AssignmentPoints::LIMIT
                || !in_array($row['excused'], [0, 1, '0', '1', true, false], true)
            ) {
                throw new CorruptHistoryException();
            }
            return $item + [
                'assignment_id' => new EntityId($row['assignment_id'])->value,
                'earned_hundredths' => $earned,
                'excused' => (bool) $row['excused'],
            ];
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $row['held_on']);
        if (
            !$date || $date->format('Y-m-d') !== $row['held_on']
            || !in_array($row['status'], ['present', 'absent', 'late', 'excused'], true)
        ) {
            throw new CorruptHistoryException();
        }
        return $item + ['held_on' => $row['held_on'], 'status' => $row['status']];
    }
}
