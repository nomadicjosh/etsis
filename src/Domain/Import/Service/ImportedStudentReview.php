<?php

declare(strict_types=1);

namespace Domain\Import\Service;

use Domain\Audit\Repository\AuditTrail;
use Domain\Catalog\Service\CatalogEnrollment;
use Domain\Import\Event\ImportedStudentRecordWasRejected;
use Domain\Import\Event\ImportedStudentRecordWasVerified;
use Domain\Import\Repository\StudentImportRepository;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\StudentProgram;

use function Codefy\Framework\Helpers\trans;

/**
 * Staff review of imported student records. Verifying creates the student and its first program with the same
 * current-state rows matriculation creates, and records who verified it and why; the record's earlier history in
 * the source system stays unknown. Rejecting keeps the record, marked rejected. Neither changes the person.
 */
final readonly class ImportedStudentReview
{
    public const int PAGE = 25;
    public const int BULK = 100;

    public function __construct(
        private StudentImportRepository $imports,
        private ImportedStudentLedger $ledger,
        private CatalogEnrollment $catalog,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {
    }

    /** @return array<string,mixed> */
    public function page(string $state = 'unverified', ?EntityId $job = null, ?EntityId $after = null): array
    {
        $actor = $this->access->requirePermission('sis:student:read');
        if (!in_array($state, ['unverified', 'verified', 'rejected'], true)) {
            throw new \InvalidArgumentException(trans('Choose unverified, verified or rejected records.'));
        }
        $rows = $this->imports->page($state, $job, $after, self::PAGE + 1);
        $this->audit->record($actor, 'student_import.review_opened', $job ?? $actor);
        if ($this->access->requirePermission('sis:student:read')->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        $items = array_map(self::describe(...), array_slice($rows, 0, self::PAGE));
        return [
            'state' => $state,
            'job_id' => $job?->value,
            'after' => $after?->value,
            'items' => $items,
            'next_after' => count($rows) > self::PAGE ? $items[self::PAGE - 1]['id'] : null,
            // Bulk verification states this count back; it is capped so the check stays bounded.
            'job_unverified' => $job === null ? null : count($this->imports->unverifiedInJob($job, self::BULK + 1)),
            'can_decide' => $this->can('sis:registration:manage'),
        ];
    }

    /** @return array<string,mixed> */
    public function record(EntityId $id): array
    {
        $this->access->requirePermission('sis:student:read');
        $record = $this->imports->record($id) ?? throw new RecordNotFoundException(trans('Imported record not found.'));
        return self::state($record);
    }

    public function verify(EntityId $id, int $version, #[\SensitiveParameter] string $reason): void
    {
        $actor = $this->decider();
        $reason = $this->reason($reason);
        $this->transactions->run(function () use ($id, $version, $reason, $actor): void {
            $this->verifyOne($id, $version, $reason, $actor, DerivedIdentity::from($id, 'verify.' . $version));
            $this->decider($actor);
        });
    }

    /**
     * Verifies every unverified record of one import job, up to 100 at a time. The reviewer states how many records
     * they reviewed; a different count means the job changed and nothing is verified.
     * @return array{verified:int,remaining:int}
     */
    public function verifyJob(EntityId $job, int $expected, #[\SensitiveParameter] string $reason): array
    {
        $actor = $this->decider();
        $reason = $this->reason($reason);
        if ($expected < 1 || $expected > self::BULK) {
            throw new \InvalidArgumentException(trans('Verify between one and 100 imported records at a time.'));
        }
        return $this->transactions->run(function () use ($job, $expected, $reason, $actor): array {
            $ids = $this->imports->unverifiedInJob($job, self::BULK + 1);
            if (count($ids) !== $expected && !(count($ids) > self::BULK && $expected === self::BULK)) {
                throw new ConcurrentModificationException(trans(
                    'The unverified records in this import changed. Review the list again.',
                ));
            }
            $ids = array_slice($ids, 0, $expected);
            foreach ($ids as $value) {
                $id = new EntityId($value);
                $record = $this->imports->lock($id) ?? throw new ConcurrentModificationException();
                $this->verifyOne($id, (int) $record['version'], $reason, $actor, DerivedIdentity::from(
                    $id,
                    'verify.' . $record['version'],
                ));
            }
            $this->audit->record($actor, 'student_import.job_verified', $job);
            $this->decider($actor);
            $remaining = count($this->imports->unverifiedInJob($job, self::BULK + 1));
            return ['verified' => count($ids), 'remaining' => $remaining];
        });
    }

    /**
     * Verification while an import is applied: the confirming staff member verifies the records that passed every
     * check. The caller owns the transaction and has already checked the import authority.
     */
    public function verifyWithinImport(EntityId $id, EntityId $actor, #[\SensitiveParameter] string $reason): void
    {
        $this->decider($actor);
        $this->verifyOne($id, 1, $this->reason($reason), $actor, DerivedIdentity::from($id, 'verify.1'));
    }

    public function forAccess(StudentAccess $access): self
    {
        return new self(
            $this->imports,
            $this->ledger,
            $this->catalog,
            $access,
            $this->transactions,
            $this->audit,
            $this->clock,
        );
    }

    public function reject(EntityId $id, int $version, #[\SensitiveParameter] string $reason): void
    {
        $actor = $this->decider();
        $reason = $this->reason($reason);
        $this->transactions->run(function () use ($id, $version, $reason, $actor): void {
            $record = $this->imports->lock($id)
                ?? throw new RecordNotFoundException(trans('Imported record not found.'));
            $operation = DerivedIdentity::from($id, 'reject.' . $version);
            if ($this->replayed($record, $version, 'rejected', $actor)) {
                return;
            }
            $this->fresh($record, $version);
            $root = $this->ledger->load($id);
            if ($root->playhead() !== $version || $root->state() !== 'unverified') {
                throw new ConcurrentModificationException(
                    trans('The imported student record changed. Review it again.'),
                );
            }
            $this->ledger->append($root, ImportedStudentRecordWasRejected::class, [
                'decision_id' => $operation->value,
                'previous_decision_id' => $root->decision(),
            ], $operation, $actor, $reason);
            $this->imports->update($id, $version, ['state' => 'rejected', 'version' => $version + 1,
                'decided_by' => $actor->value, 'decided_at' => $this->clock->now()->getTimestamp(),
                'updated_at' => $this->clock->now()->getTimestamp()]);
            $this->audit->record($actor, 'student_import.record_rejected', $id);
            $this->decider($actor);
        });
    }

    private function verifyOne(
        EntityId $id,
        int $version,
        #[\SensitiveParameter] string $reason,
        EntityId $actor,
        EntityId $operation,
    ): void {
        $record = $this->imports->lock($id) ?? throw new RecordNotFoundException(trans('Imported record not found.'));
        if ($this->replayed($record, $version, 'verified', $actor)) {
            return;
        }
        $this->fresh($record, $version);
        $person = new EntityId($record['person_id']);
        if ($this->imports->studentForPerson($person) !== null) {
            throw new ConcurrentModificationException(trans(
                'This person became a student after the import. Reject this record and add the program from the ' .
                'student record.',
            ));
        }
        $root = $this->ledger->load($id);
        $facts = [
            'program_id' => $record['program_id'],
            'start_term_id' => $record['start_term_id'],
            'status' => $record['status'],
            'end_term_id' => $record['end_term_id'],
        ];
        if ($root->playhead() !== $version || $root->state() !== 'unverified' || $root->currentFacts() !== $facts) {
            throw new ConcurrentModificationException(trans('The imported student record changed. Review it again.'));
        }
        $student = DerivedIdentity::from($operation, 'student');
        $assignment = DerivedIdentity::from($operation, 'program');
        $active = $record['status'] === 'active';
        // Withdrawn and graduated students arrive with their program closed. No graduation or credential is
        // inferred: conferral stays a separate decision with its own evidence.
        $programStatus = in_array($record['status'], ['withdrawn', 'graduated'], true) ? 'closed' : 'active';
        $this->imports->createStudent(
            $student,
            $assignment,
            $person,
            new EntityId($record['program_id']),
            new EntityId($record['start_term_id']),
            $active,
            $programStatus,
        );
        $this->catalog->initialize(new StudentProgram(
            $assignment,
            $student,
            new EntityId($record['program_id']),
            new EntityId($record['start_term_id']),
            $programStatus,
        ), $actor);
        $this->ledger->append($root, ImportedStudentRecordWasVerified::class, [
            'decision_id' => $operation->value,
            'previous_decision_id' => $root->decision(),
            'student_id' => $student->value,
            'assignment_id' => $assignment->value,
            'facts' => $facts,
        ], $operation, $actor, $reason);
        $now = $this->clock->now()->getTimestamp();
        $this->imports->update($id, $version, ['state' => 'verified', 'version' => $version + 1,
            'decided_by' => $actor->value, 'decided_at' => $now, 'updated_at' => $now,
            'student_id' => $student->value, 'assignment_id' => $assignment->value]);
        $this->audit->record($actor, 'student_import.record_verified', $id);
        $this->audit->record($actor, 'student.created_from_import', $student);
    }

    /** A repeated decision by the same reviewer after a lost reply returns without recording anything again. */
    private function replayed(array $record, int $version, string $state, EntityId $actor): bool
    {
        if ($record['state'] === $state && (int) $record['version'] === $version + 1) {
            if ($record['decided_by'] !== $actor->value) {
                throw new ConcurrentModificationException(trans('Another reviewer decided this record. Reload it.'));
            }
            return true;
        }
        return false;
    }

    private function fresh(array $record, int $version): void
    {
        if ($record['state'] !== 'unverified' || (int) $record['version'] !== $version) {
            throw new ConcurrentModificationException(trans('The imported student record changed. Review it again.'));
        }
    }

    /** @return array<string,mixed> */
    private static function describe(array $row): array
    {
        return [
            'id' => $row['id'],
            'job_id' => $row['job_id'],
            'source' => $row['source'],
            'external_id' => $row['external_id'],
            'given_name' => $row['given_name'],
            'family_name' => $row['family_name'],
            'institutional_id' => $row['institutional_id'],
            'directory_restricted' => (bool) $row['directory_restricted'],
            'person_created' => (bool) $row['person_created'],
            'program_code' => $row['program_code'],
            'program_title' => $row['program_title'],
            'start_term_code' => $row['start_term_code'],
            'end_term_code' => $row['end_term_code'],
            'status' => $row['status'],
            'state' => $row['state'],
            'version' => (int) $row['version'],
            'student_id' => $row['student_id'],
        ];
    }

    /** @return array<string,mixed> */
    private static function state(array $record): array
    {
        return [
            'id' => $record['id'],
            'state' => $record['state'],
            'version' => (int) $record['version'],
            'student_id' => $record['student_id'],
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

    private function decider(?EntityId $expected = null): EntityId
    {
        $actor = $this->access->requirePermission('sis:registration:manage');
        if (
            $this->access->requirePermission('sis:student:read')->value !== $actor->value ||
            ($expected !== null && $expected->value !== $actor->value)
        ) {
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
