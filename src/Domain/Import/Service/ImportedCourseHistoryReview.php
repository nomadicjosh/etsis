<?php

declare(strict_types=1);

namespace Domain\Import\Service;

use Domain\AcademicRecord\Service\ImportedCreditLedger;
use Domain\AcademicRecord\Service\WorkPursuitLedger;
use Domain\AcademicRecord\ValueObject\GradeSnapshot;
use Domain\Audit\Repository\AuditTrail;
use Domain\Gradebook\Service\AcademicGradeCatalog;
use Domain\Import\Event\ImportedCourseHistoryWasRejected;
use Domain\Import\Event\ImportedCourseHistoryWasVerified;
use Domain\Import\ImportedCourseHistoryRecord;
use Domain\Import\Repository\CourseHistoryImportRepository;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transfer\Service\ImportedTransferCredits;
use InvalidArgumentException;
use Throwable;

use function Codefy\Framework\Helpers\trans;

/**
 * Staff review of imported past course grades and transfer credit. Verifying accepts a student's imported rows into
 * the academic record as imported credit, attributed to the reviewer with the reason, the source and the import job,
 * and queues the student's standing check. Rejecting keeps the row, marked rejected. Unverified rows count nowhere.
 */
final readonly class ImportedCourseHistoryReview
{
    public const int PAGE = 25;
    /** Bulk verification covers at most this many students per action. */
    public const int BULK = 100;
    /** One student's unverified rows reviewed and verified together. */
    public const int STUDENT_ROWS = 200;

    public function __construct(
        private CourseHistoryImportRepository $imports,
        private ImportedCourseHistoryLedger $ledger,
        private ImportedCreditLedger $credits,
        private ImportedTransferCredits $transfers,
        private WorkPursuitLedger $pursuits,
        private AcademicGradeCatalog $grades,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {
    }

    public function forAccess(StudentAccess $access): self
    {
        return new self(
            $this->imports,
            $this->ledger,
            $this->credits,
            $this->transfers,
            $this->pursuits,
            $this->grades,
            $access,
            $this->transactions,
            $this->audit,
            $this->clock,
        );
    }

    /** @return array<string,mixed> */
    public function page(
        string $state = 'unverified',
        ?EntityId $job = null,
        ?EntityId $student = null,
        ?EntityId $after = null,
    ): array {
        $actor = $this->access->requirePermission('sis:student:read');
        if (!in_array($state, ['unverified', 'verified', 'rejected'], true)) {
            throw new InvalidArgumentException(trans('Choose unverified, verified or rejected records.'));
        }
        $rows = $this->imports->page($state, $job, $student, $after, self::PAGE + 1);
        $this->audit->record($actor, 'course_history_import.review_opened', $student ?? $job ?? $actor);
        if ($this->access->requirePermission('sis:student:read')->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        $items = array_map(self::describe(...), array_slice($rows, 0, self::PAGE));
        return [
            'state' => $state,
            'job_id' => $job?->value,
            'student_id' => $student?->value,
            'items' => $items,
            'next_after' => count($rows) > self::PAGE ? $items[self::PAGE - 1]['id'] : null,
            'job_students' => $job === null ? null
                : count($this->imports->unverifiedStudentsInJob($job, self::BULK + 1)),
            'can_verify' => $this->can('sis:gradebook:amend'),
            'can_verify_transfer' => $this->can('sis:gradebook:amend') && $this->can('sis:transfer:manage'),
        ];
    }

    /**
     * One student's unverified imported rows, with totals and a simple GPA estimate before and after verifying.
     * @return array<string,mixed>
     */
    public function student(EntityId $student, ?EntityId $job = null): array
    {
        $actor = $this->access->requirePermission('sis:student:read');
        $rows = $this->imports->unverifiedForStudent($student, $job, self::STUDENT_ROWS + 1);
        if (count($rows) > self::STUDENT_ROWS) {
            throw new InvalidArgumentException(trans(
                'This student has more than 200 unverified imported rows. Verify them by import job.',
            ));
        }
        $items = [];
        $pending = ['attempted_milli' => 0, 'completed_milli' => 0, 'gpa_milli' => 0, 'points_milli' => 0];
        foreach ($rows as $row) {
            $item = self::describe($row);
            try {
                $grade = $this->grade($row);
                $quantities = $grade->quantities((int) $row['attempted_milli'], 'A');
                $item['completed_milli'] = $quantities['completed_milli'];
                $item['counts_gpa'] = $grade->facts['counts_gpa'];
                $pending['attempted_milli'] += $quantities['attempted_milli'];
                $pending['completed_milli'] += $quantities['completed_milli'];
                if ($grade->facts['counts_gpa'] && !($row['kind'] === 'transfer')) {
                    $pending['gpa_milli'] += $quantities['attempted_milli'];
                    $pending['points_milli'] += $quantities['grade_points_milli'];
                }
            } catch (Throwable) {
                $item['grade_problem'] = trans('This grade is no longer in the program\'s grading scale.');
            }
            $items[] = $item;
        }
        $current = $this->imports->institutionalGpaTotals($student);
        $this->audit->record($actor, 'course_history_import.student_reviewed', $student);
        if ($this->access->requirePermission('sis:student:read')->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        $gpa = static fn(int $points, int $credits): ?string => $credits === 0 ? null
            : number_format(intdiv($points * 1000, $credits) / 1000, 3, '.', '');
        return [
            'student_id' => $student->value,
            'job_id' => $job?->value,
            'items' => $items,
            'totals' => $pending,
            // An estimate from institutional grades only, before repeat rules; the transcript applies the policy.
            'gpa_before' => $gpa($current['points_milli'], $current['gpa_milli']),
            'gpa_after' => $gpa(
                $current['points_milli'] + $pending['points_milli'],
                $current['gpa_milli'] + $pending['gpa_milli'],
            ),
            'can_verify' => $this->can('sis:gradebook:amend'),
            'can_verify_transfer' => $this->can('sis:gradebook:amend') && $this->can('sis:transfer:manage'),
        ];
    }

    /**
     * Verifies every unverified imported row of one student (optionally of one job). The reviewer states how many
     * rows they reviewed; a different count means the rows changed and nothing is verified.
     * @return array{verified:int}
     */
    public function verifyStudent(
        EntityId $student,
        ?EntityId $job,
        int $expected,
        #[\SensitiveParameter] string $reason,
    ): array {
        $reason = $this->reason($reason);
        $actor = $this->decider();
        return $this->transactions->run(function () use ($student, $job, $expected, $reason, $actor): array {
            $this->imports->lockStudent($student);
            $rows = $this->imports->unverifiedForStudent($student, $job, self::STUDENT_ROWS + 1);
            if (count($rows) !== $expected || $expected < 1 || $expected > self::STUDENT_ROWS) {
                throw new ConcurrentModificationException(trans(
                    'The unverified rows for this student changed. Review them again.',
                ));
            }
            foreach ($rows as $row) {
                $this->verifyOne(new EntityId($row['id']), (int) $row['version'], $reason, $actor);
            }
            $this->audit->record($actor, 'course_history_import.student_verified', $student);
            $this->decider($actor);
            return ['verified' => count($rows)];
        });
    }

    /**
     * Verifies the unverified rows of up to 100 students of one import job. The reviewer states how many students
     * they reviewed; a different count means the job changed and nothing is verified.
     * @return array{students:int,verified:int,remaining:int}
     */
    public function verifyJob(EntityId $job, int $expected, #[\SensitiveParameter] string $reason): array
    {
        $reason = $this->reason($reason);
        $actor = $this->decider();
        if ($expected < 1 || $expected > self::BULK) {
            throw new InvalidArgumentException(trans('Verify between one and 100 students at a time.'));
        }
        return $this->transactions->run(function () use ($job, $expected, $reason, $actor): array {
            $students = $this->imports->unverifiedStudentsInJob($job, self::BULK + 1);
            if (count($students) !== $expected && !(count($students) > self::BULK && $expected === self::BULK)) {
                throw new ConcurrentModificationException(trans(
                    'The students with unverified rows in this import changed. Review the list again.',
                ));
            }
            $verified = 0;
            foreach (array_slice($students, 0, $expected) as $value) {
                $student = new EntityId($value);
                $this->imports->lockStudent($student);
                $rows = $this->imports->unverifiedForStudent($student, $job, self::STUDENT_ROWS + 1);
                if (count($rows) > self::STUDENT_ROWS) {
                    throw new InvalidArgumentException(trans(
                        'A student in this import has more than 200 unverified rows. Verify that student alone.',
                    ));
                }
                foreach ($rows as $row) {
                    $this->verifyOne(new EntityId($row['id']), (int) $row['version'], $reason, $actor);
                    $verified++;
                }
            }
            $this->audit->record($actor, 'course_history_import.job_verified', $job);
            $this->decider($actor);
            return ['students' => min($expected, count($students)), 'verified' => $verified,
                'remaining' => count($this->imports->unverifiedStudentsInJob($job, self::BULK + 1))];
        });
    }

    /**
     * Verification while an import is applied: the confirming staff member verifies the rows that passed every
     * check. The caller owns the transaction and has already checked the import authority.
     * @param list<EntityId> $records
     */
    public function verifyWithinImport(array $records, EntityId $actor, #[\SensitiveParameter] string $reason): void
    {
        $this->decider($actor, $records === [] ? [] : array_map(
            fn(EntityId $id): string => ($this->imports->record($id) ?? [])['kind'] ?? 'course',
            $records,
        ));
        foreach ($records as $id) {
            $row = $this->imports->record($id) ?? throw new ConcurrentModificationException();
            $this->imports->lockStudent(new EntityId($row['student_id']));
            $this->verifyOne($id, (int) $row['version'], $reason, $actor);
        }
    }

    public function reject(EntityId $id, int $version, #[\SensitiveParameter] string $reason): void
    {
        $reason = $this->reason($reason);
        $actor = $this->decider();
        $this->transactions->run(function () use ($id, $version, $reason, $actor): void {
            $record = $this->imports->lock($id)
                ?? throw new RecordNotFoundException(trans('Imported record not found.'));
            if ($record['state'] === 'rejected' && (int) $record['version'] === $version + 1) {
                if ($record['decided_by'] !== $actor->value) {
                    throw new ConcurrentModificationException(
                        trans('Another reviewer decided this record. Reload it.'),
                    );
                }
                return;
            }
            $this->fresh($record, $version);
            $root = $this->ledger->load($id);
            if ($root->playhead() !== $version || $root->state() !== 'unverified') {
                throw new ConcurrentModificationException(trans('The imported record changed. Review it again.'));
            }
            $operation = DerivedIdentity::from($id, 'reject.' . $version);
            $this->ledger->append($root, ImportedCourseHistoryWasRejected::class, [
                'decision_id' => $operation->value,
                'previous_decision_id' => $root->decision(),
            ], $operation, $actor, $reason);
            $now = $this->clock->now()->getTimestamp();
            $this->imports->update($id, $version, ['state' => 'rejected', 'version' => $version + 1,
                'decided_by' => $actor->value, 'decided_at' => $now, 'updated_at' => $now]);
            $this->audit->record($actor, 'course_history_import.record_rejected', $id);
            $this->decider($actor);
        });
    }

    /**
     * Corrects the grade or credits of verified imported coursework as a new attributed decision; the accepted
     * original stays in the history. Imported transfer credit uses the ordinary transfer credit correction.
     */
    public function correct(
        EntityId $id,
        int $version,
        int $attemptedMilli,
        string $gradeCode,
        #[\SensitiveParameter] string $reason,
    ): void {
        $reason = $this->reason($reason);
        $actor = $this->corrector();
        if ($attemptedMilli < 0 || $attemptedMilli > 999999) {
            throw new InvalidArgumentException(trans('Use credits from 0 to 999.999.'));
        }
        $this->transactions->run(function () use ($id, $version, $attemptedMilli, $gradeCode, $reason, $actor): void {
            $record = $this->imports->record($id)
                ?? throw new RecordNotFoundException(trans('Imported record not found.'));
            if ($record['state'] !== 'verified' || $record['kind'] !== 'course' || $record['credit_id'] === null) {
                throw new ValidationException([['field' => 'record', 'message' => trans(
                    'Only verified imported course grades are corrected here. Correct transfer credit from the ' .
                    'transfer credit record.',
                )]]);
            }
            $this->imports->lockStudent(new EntityId($record['student_id']));
            $grade = $this->grade(['grade_code' => strtoupper(trim($gradeCode))] + $record);
            $operation = DerivedIdentity::from(new EntityId($record['credit_id']), 'correct.' . $version);
            $this->credits->correct(
                new EntityId($record['credit_id']),
                $version,
                $attemptedMilli,
                $grade->facts,
                $operation,
                $actor,
                $reason,
            );
            $this->audit->record($actor, 'course_history_import.credit_corrected', new EntityId($record['credit_id']));
            $this->corrector($actor);
        });
    }

    /** Current history of a verified imported course credit, for the correction form. @return array<string,mixed> */
    public function credit(EntityId $id): array
    {
        $this->access->requirePermission('sis:student:read');
        $record = $this->imports->record($id) ?? throw new RecordNotFoundException(trans('Imported record not found.'));
        if ($record['state'] !== 'verified' || $record['credit_id'] === null || $record['kind'] !== 'course') {
            throw new RecordNotFoundException(trans('Imported coursework not found.'));
        }
        $root = $this->credits->load(new EntityId($record['credit_id']));
        $facts = $this->credits->assertProjection($root);
        return [
            'id' => $record['id'],
            'credit_id' => $facts['id'],
            'version' => $root->playhead(),
            'course_code' => $facts['course_code'],
            'attempted_milli' => $facts['attempted_milli'],
            'completed_milli' => $facts['completed_milli'],
            'grade_code' => $root->grade()['code'] ?? null,
            'original_grade_code' => $root->original()['grade']['code'] ?? null,
            'original_attempted_milli' => $root->original()['credit']['attempted_milli'] ?? null,
        ];
    }

    private function verifyOne(EntityId $id, int $version, #[\SensitiveParameter] string $reason, EntityId $actor): void
    {
        $record = $this->imports->lock($id) ?? throw new RecordNotFoundException(trans('Imported record not found.'));
        $this->fresh($record, $version);
        $root = $this->ledger->load($id);
        $facts = self::facts($record);
        if ($root->playhead() !== $version || $root->state() !== 'unverified' || $root->currentFacts() !== $facts) {
            throw new ConcurrentModificationException(trans('The imported record changed. Review it again.'));
        }
        if ($facts['kind'] === 'transfer' && !$this->can('sis:transfer:manage')) {
            throw new AccessDeniedException(trans('Verifying imported transfer credit needs the transfer duty.'));
        }
        $operation = DerivedIdentity::from($id, 'verify.' . $version);
        $credit = DerivedIdentity::from($operation, 'credit');
        // Each stream write has its own operation reference; the verification decision names them all.
        $accept = DerivedIdentity::from($operation, 'accept');
        $grade = $this->grade($record);
        $course = $this->imports->course(new EntityId($facts['course_id']));
        $term = $this->imports->term(new EntityId($facts['term_id']));
        $student = new EntityId($facts['student_id']);
        $assignment = new EntityId($facts['assignment_id']);
        if (!$this->imports->assignmentBelongs($assignment, $student)) {
            throw new ConcurrentModificationException(
                trans('The student\'s program changed. Review the import again.'),
            );
        }
        $quantities = $grade->quantities($facts['attempted_milli'], 'A');
        $base = [
            'id' => $credit->value,
            'student_id' => $student->value,
            'course_id' => $course['id'],
            'term_id' => $term['id'],
            'source_id' => $id->value,
            'course_code' => mb_substr($course['code'], 0, 96),
            'course_title' => mb_substr($course['title'], 0, 191),
        ];
        if ($facts['kind'] === 'course') {
            $accepted = $base + ['credit_type' => 'institutional'] + $quantities + [
                'grade_id' => $grade->facts['id'], 'status' => 'A', 'version' => 0, 'course_version_id' => null,
            ];
            $this->credits->establish($accepted, $grade->facts, [
                'source' => $record['source'], 'source_record' => $record['external_id'],
                'import_record_id' => $id->value, 'job_id' => $record['job_id'],
                'assignment_id' => $assignment->value, 'term_code' => $term['code'],
            ], $accept, $actor, $reason);
        } else {
            if (!$grade->facts['passes']) {
                throw new ValidationException([['field' => 'grade', 'message' => trans(
                    'Transfer credit needs a passing grade.',
                )]]);
            }
            $accepted = $base + ['credit_type' => 'transfer', 'attempted_milli' => $facts['attempted_milli'],
                'completed_milli' => $facts['attempted_milli'],
                'grade_points_milli' => $grade->facts['counts_gpa']
                    ? intdiv($facts['attempted_milli'] * $grade->facts['points_milli'], 1000) : 0,
                'grade_id' => $grade->facts['id'], 'status' => 'A', 'version' => 0];
            $this->transfers->establish($accepted, $grade->facts, [
                'award_id' => $id->value, 'student_id' => $student->value, 'equivalency_id' => null,
                'course_id' => $course['id'], 'term_id' => $term['id'], 'completed_on' => $facts['completed_on'],
                'institution_id' => $facts['institution_id'], 'institution_code' => $facts['institution_code'],
                'institution_name' => $facts['institution_name'], 'external_course_id' => null,
                'external_code' => $facts['external_course_code'], 'external_title' => $facts['external_course_title'],
                'term_code' => $term['code'], 'equivalency' => null, 'grade_rank' => null,
            ], [
                'import_record_id' => $id->value, 'source' => $record['source'],
                'source_record' => $record['external_id'], 'job_id' => $record['job_id'],
                'assignment_id' => $assignment->value, 'recorded_grade' => $facts['recorded_grade'],
            ], $accept, $actor, $reason);
            $this->imports->markStandingRecheck($student);
        }
        $this->pursuits->attributeNew($accepted, $assignment, $actor);
        $this->ledger->append($root, ImportedCourseHistoryWasVerified::class, [
            'decision_id' => $operation->value,
            'previous_decision_id' => $root->decision(),
            'credit_id' => $credit->value,
            'facts' => $facts,
        ], $operation, $actor, $reason);
        $now = $this->clock->now()->getTimestamp();
        $this->imports->update($id, $version, ['state' => 'verified', 'version' => $version + 1,
            'decided_by' => $actor->value, 'decided_at' => $now, 'updated_at' => $now, 'credit_id' => $credit->value]);
        $this->audit->record($actor, 'course_history_import.record_verified', $id);
    }

    /** @param array<string,mixed> $record */
    private function grade(array $record): GradeSnapshot
    {
        return GradeSnapshot::fromRow($this->grades->byCode(
            $record['grade_code'],
            new EntityId($record['student_id']),
            assignment: new EntityId($record['assignment_id']),
        ));
    }

    /** @param array<string,mixed> $record @return array<string,mixed> */
    public static function facts(array $record): array
    {
        $facts = [];
        foreach (ImportedCourseHistoryRecord::FACTS as $field) {
            $facts[$field] = $record[$field];
        }
        $facts['attempted_milli'] = (int) $facts['attempted_milli'];
        return $facts;
    }

    private function fresh(array $record, int $version): void
    {
        if ($record['state'] !== 'unverified' || (int) $record['version'] !== $version) {
            throw new ConcurrentModificationException(trans('The imported record changed. Review it again.'));
        }
    }

    /** @return array<string,mixed> */
    private static function describe(array $row): array
    {
        return [
            'id' => $row['id'],
            'kind' => $row['kind'],
            'job_id' => $row['job_id'],
            'source' => $row['source'],
            'external_id' => $row['external_id'],
            'student_id' => $row['student_id'],
            'given_name' => $row['given_name'],
            'family_name' => $row['family_name'],
            'institutional_id' => $row['institutional_id'],
            'directory_restricted' => (bool) $row['directory_restricted'],
            'term_code' => $row['term_code'],
            'course_code' => $row['course_code'],
            'course_title' => $row['course_title'],
            'attempted_milli' => (int) $row['attempted_milli'],
            'grade_code' => $row['grade_code'],
            'institution_name' => $row['institution_name'],
            'external_course_code' => $row['external_course_code'],
            'recorded_grade' => $row['recorded_grade'],
            'state' => $row['state'],
            'version' => (int) $row['version'],
            'credit_id' => $row['credit_id'],
        ];
    }

    private function reason(#[\SensitiveParameter] string $value): string
    {
        $value = trim($value);
        if (
            $value === '' || mb_strlen($value) > 1000 || !mb_check_encoding($value, 'UTF-8') ||
            preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) === 1
        ) {
            throw new ValidationException([
                ['field' => 'reason', 'message' => trans('Give a reason of up to 1,000 characters.')],
            ]);
        }
        return $value;
    }

    /** @param list<string> $kinds */
    private function decider(?EntityId $expected = null, array $kinds = []): EntityId
    {
        $actor = $this->access->requirePermission('sis:gradebook:amend');
        $duties = ['sis:student:read', ...(in_array('transfer', $kinds, true) ? ['sis:transfer:manage'] : [])];
        foreach ($duties as $duty) {
            if ($this->access->requirePermission($duty)->value !== $actor->value) {
                throw new AccessDeniedException(trans('The reviewer changed.'));
            }
        }
        if ($expected !== null && $expected->value !== $actor->value) {
            throw new AccessDeniedException(trans('The reviewer changed.'));
        }
        return $actor;
    }

    private function corrector(?EntityId $expected = null): EntityId
    {
        $actor = $this->decider($expected);
        if ($this->access->requirePermission('sis:gradebook:closed')->value !== $actor->value) {
            throw new AccessDeniedException(trans('The reviewer changed.'));
        }
        return $actor;
    }

    private function can(string $permission): bool
    {
        try {
            $this->access->requirePermission($permission);
            return true;
        } catch (AccessDeniedException) {
            return false;
        }
    }
}
