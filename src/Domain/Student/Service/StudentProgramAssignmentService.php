<?php

declare(strict_types=1);

namespace Domain\Student\Service;

use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Catalog\Repository\CatalogYearRepository;
use Domain\Communications\Service\MessageCipher;
use Domain\Gradebook\ValueObject\PublishedGradeId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventEvidence;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Event\PrimaryProgramWasSelected;
use Domain\Student\Event\StudentProgramWasAssigned;
use Domain\Student\Event\StudentProgramWasReplaced;
use Domain\Student\Repository\StudentRecordRepository;
use Domain\Student\Student;
use Domain\Student\StudentProgram;
use JsonException;
use Qubus\Exception\Data\TypeException;

use function Codefy\Framework\Helpers\trans;

final readonly class StudentProgramAssignmentService
{
    public function __construct(
        private StudentRecordRepository $students,
        private AdmissionsRepository $admissions,
        private StudentProgramStatusLedger $ledger,
        private StudentPrimaryProgramLedger $primary,
        private StudentActivityLedger $activity,
        private CatalogYearRepository $catalogs,
        private ProgramEntryContext $entry,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private MessageCipher $cipher,
        private Clock $clock,
        private HistoricalEventEvidence $evidence,
    ) {
    }

    /** @return array<string,mixed> */
    public function review(
        EntityId $student,
        EntityId $program,
        EntityId $term,
        string $revision,
        #[\SensitiveParameter] string $reason,
    ): array {
        $actor = $this->access->requirePermission("sis:registration:manage");
        if (
            !mb_check_encoding($reason, "UTF-8") ||
            trim($reason) === "" ||
            mb_strlen($reason) > 10000 ||
            preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $reason)
        ) {
            throw new ValidationException([
                ["field" => "reason", "message" => "Enter a reason of up to 10,000 characters."],
            ]);
        }
        return $this->transactions->run(function () use (
            $student,
            $program,
            $term,
            $revision,
            $reason,
            $actor,
        ): array {
            $s = $this->lock($student, $program, $term, $actor);
            if (!hash_equals($this->revision($s), $revision)) {
                throw new ConcurrentModificationException(
                    "Reload the student record before reviewing an additional program.",
                );
            }
            $this->ledger->assertCanAssign($student, $program, $term);
            $source = $this->entry->proposal($program, $term);
            $assignment = EntityId::generate();
            $token = $this->cipher->seal(
                json_encode(
                    [
                        "purpose" => "student-program-assignment.v1",
                        "student" => $student->value,
                        "program" => $program->value,
                        "term" => $term->value,
                        "assignment" => $assignment->value,
                        "actor" => $actor->value,
                        "reason" => trim($reason),
                        "context" => $this->context($s, $source),
                        "expires" => $this->clock->now()->getTimestamp() + 1200,
                    ],
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE,
                ),
            );
            return [
                'operation_id' => $assignment->value,
                'assignment_id' => $assignment->value,
                'student_id' => $student->value,
                'program_id' => $program->value,
                'entry_term_id' => $term->value,
                "source" => $source,
                "review_token" => $token,
                "effective_on" => $this->clock->now()->format("Y-m-d"),
            ];
        });
    }
    /** @return array<string,mixed> */
    public function commit(
        EntityId $student,
        #[\SensitiveParameter] string $token,
        ?EntityId $correlation = null,
    ): array {
        $actor = $this->access->requirePermission("sis:registration:manage");
        [$program, $term, $id, $p] = $this->assignmentReview($student, $token, $actor);
        return $this->transactions->run(function () use (
            $student,
            $program,
            $term,
            $id,
            $p,
            $actor,
            $correlation
        ): array {
            $s = $this->lock($student, $program, $term, $actor);
            $accepted = $this->acceptedAssignment($s, $student, $program, $term, $id, $actor, $correlation ?? $id);
            if ($accepted !== null) {
                return $accepted;
            }
            $reviewedSource = $this->entry->proposal($program, $term);
            if (
                $p["expires"] < $this->clock->now()->getTimestamp() ||
                !hash_equals($p["context"], $this->context($s, $reviewedSource))
            ) {
                throw new ConcurrentModificationException(
                    "The assignment review expired or its context changed. Review it again.",
                );
            }
            $this->ledger->assertCanAssign($student, $program, $term);
            $assignment = new StudentProgram($id, $student, $program, $term);
            $this->students->addAssignment($assignment);
            $source = $this->entry->initialize($assignment, $actor, $reviewedSource);
            $result = $this->ledger->assigned($assignment, $source, $actor, $p["reason"], $correlation);
            $this->audit->record($actor, "student.program_assigned", $student);
            [$current, $pursuit] = $this->checkAssignmentReceipt($s, $assignment, $actor, $correlation ?? $id, $result);
            $this->entry->verifyInitialized($pursuit, $source);
            if (
                $p["expires"] < $this->clock->now()->getTimestamp() ||
                !hash_equals($p["context"], $this->context($current, $reviewedSource)) ||
                $this->ledger->verify($pursuit) !== $result["version"]
            ) {
                throw new ConcurrentModificationException("The assignment context changed. Review it again.");
            }
            return $result;
        });
    }

    /**
     * The confirmed result of a reviewed assignment, read back without recording anything.
     *
     * @return array<string,mixed>
     */
    public function assignedResult(EntityId $student, #[\SensitiveParameter] string $token): array
    {
        $actor = $this->access->requirePermission("sis:registration:manage");
        [$program, $term, $id] = $this->assignmentReview($student, $token, $actor);
        return $this->transactions->run(function () use ($student, $program, $term, $id, $actor): array {
            $s = $this->lock($student, $program, $term, $actor);
            return $this->acceptedAssignment($s, $student, $program, $term, $id, $actor, $id)
                ?? throw new RecordNotFoundException(trans("No confirmed program assignment matches this review."));
        });
    }

    /** @return array{EntityId,EntityId,EntityId,array<string,mixed>} */
    private function assignmentReview(
        EntityId $student,
        #[\SensitiveParameter] string $token,
        EntityId $actor,
    ): array {
        try {
            if (strlen($token) > 100000) {
                throw new \InvalidArgumentException();
            }
            $p = json_decode($this->cipher->open($token), true, 8, JSON_THROW_ON_ERROR);
            if (
                !is_array($p) ||
                count($p) !== 9 ||
                ($p["purpose"] ?? null) !== "student-program-assignment.v1" ||
                ($p["student"] ?? null) !== $student->value ||
                ($p["actor"] ?? null) !== $actor->value ||
                !is_string($p["program"] ?? null) ||
                !is_string($p["term"] ?? null) ||
                !is_string($p["assignment"] ?? null) ||
                !is_string($p["reason"] ?? null) ||
                !is_string($p["context"] ?? null) ||
                !is_int($p["expires"] ?? null)
            ) {
                throw new \InvalidArgumentException();
            }
            return [new EntityId($p["program"]), new EntityId($p["term"]), new EntityId($p["assignment"]), $p];
        } catch (\Throwable) {
            throw new ValidationException([
                ["field" => "review_token", "message" => "Review this program assignment again."],
            ]);
        }
    }

    /** @return array<string,mixed>|null */
    private function acceptedAssignment(
        Student $s,
        EntityId $student,
        EntityId $program,
        EntityId $term,
        EntityId $id,
        EntityId $actor,
        EntityId $correlation,
    ): ?array {
        try {
            $existing = $this->students->assignment($id);
        } catch (RecordNotFoundException) {
            $existing = null;
        }
        if ($existing === null) {
            return null;
        }
        if (
            $existing->studentId->value !== $student->value ||
            $existing->programId->value !== $program->value ||
            $existing->entryTermId->value !== $term->value
        ) {
            throw new CorruptHistoryException();
        }
        $accepted = $this->ledger->receipt($existing, $id, $actor) ??
        throw new ConcurrentModificationException(
            "This assignment identity already exists. Review the record again.",
        );
        $this->checkAssignmentReceipt($s, $existing, $actor, $correlation, $accepted);
        return $accepted;
    }

    /** @return array{Student,StudentProgram} */
    private function checkAssignmentReceipt(
        Student $student,
        StudentProgram $assignment,
        EntityId $actor,
        EntityId $correlation,
        array $expected,
    ): array {
        $current = $this->lock($student->id, $assignment->programId, $assignment->entryTermId, $actor);
        $pursuit = $this->students->assignment($assignment->id);
        if ($current->personId->value !== $student->personId->value) {
            throw new AccessDeniedException();
        }
        $event = $this->recordedPart($assignment->id, $actor, $correlation);
        if (
            $event === null || !$event->event instanceof StudentProgramWasAssigned ||
            $this->ledger->receipt($pursuit, $assignment->id, $actor) !== $expected
        ) {
            throw new CorruptHistoryException();
        }
        return [$current, $pursuit];
    }
    /**
     * One reviewed replacement of the current pursuit, using the existing assignment/cohort initializer.
     * @return array<string,mixed>
     */
    public function reviewChange(
        EntityId $student,
        EntityId $program,
        EntityId $term,
        string $revision,
        #[\SensitiveParameter] string $reason,
    ): array {
        $actor = $this->access->requirePermission('sis:registration:manage');
        return $this->transactions->run(function () use ($student, $program, $term, $revision, $reason, $actor): array {
            $this->students->lock($student);
            $assignment = $this->review($student, $program, $term, $revision, $reason);
            $s = $this->admissions->student($student);
            $before = $this->primary->current($s);
            $old = $this->students->assignment(new EntityId($before['assignment_id']));
            if ($old->studentId->value !== $student->value || $old->status !== 'active') {
                throw new CorruptHistoryException();
            }
            $inner = json_decode($this->cipher->open($assignment['review_token']), true, 8, JSON_THROW_ON_ERROR);
            $data = ['purpose' => 'student-program-change', 'student' => $student->value, 'actor' => $actor->value,
                'original_assignment_id' => $old->id->value, 'original_version' => $this->ledger->verify($old),
                'primary_version' => $this->primary->verify($s), 'assignment_id' => $inner['assignment'],
                'assignment_review' => $assignment['review_token'], 'operation' => EntityId::generate()->value,
                'expires' => $inner['expires']];
            $this->changeActor($actor);
            return ['operation_id' => $data['operation'], 'assignment_id' => $data['assignment_id'],
                'student_id' => $student->value, 'program_id' => $program->value, 'entry_term_id' => $term->value,
                'before' => $before, 'source' => $assignment['source'], 'student_active' => $s->active,
                'effective_on' => $assignment['effective_on'],
                'review_token' => $this->cipher->seal(json_encode($data, JSON_THROW_ON_ERROR))];
        });
    }

    /**
     * Creates/selects the new pursuit and closes the old pursuit together; no withdrawal or credit rewrite.
     * @return array<string,mixed>
     */
    public function changeProgram(EntityId $student, #[\SensitiveParameter] string $token): array
    {
        $actor = $this->access->requirePermission('sis:registration:manage');
        [$oldId, $newId, $operation, $p] = $this->changeReview($student, $token, $actor);
        return $this->transactions->run(function () use ($student, $p, $oldId, $newId, $operation, $actor): array {
            [$s, $old] = $this->changeSubject($student, $oldId, $actor);
            $primaryOperation = \Domain\Gradebook\ValueObject\PublishedGradeId::forVersion(
                $operation,
                'program.change.primary'
            );
            $accepted = $this->acceptedChange($student, $s, $old, $oldId, $newId, $operation, $actor);
            if ($accepted !== null) {
                return $accepted;
            }
            if (
                $p['expires'] <= $this->clock->now()->getTimestamp() || $old->status !== 'active' ||
                $this->ledger->verify($old) !== $p['original_version'] ||
                $this->primary->verify($s) !== $p['primary_version'] ||
                $this->primary->current($s)['assignment_id'] !== $oldId->value
            ) {
                throw new ConcurrentModificationException(
                    'The current pursuit changed or this review expired. Review again.'
                );
            }
            $result = $this->commit($student, $p['assignment_review'], $operation);
            if ($result['assignment_id'] !== $newId->value) {
                throw new CorruptHistoryException();
            }
            $new = $this->students->assignment($newId);
            $inner = json_decode($this->cipher->open($p['assignment_review']), true, 8, JSON_THROW_ON_ERROR);
            $selected = $this->primary->select(
                $s,
                $new,
                $this->primary->selection($new),
                $primaryOperation,
                $actor,
                $inner['reason'],
                $operation
            );
            $receipt = $this->ledger->change($old, 'closed', $operation, $actor, $inner['reason'], $newId, $operation);
            $this->audit->record($actor, 'student.program_changed', $student);
            $this->changeActor($actor);
            $current = $this->admissions->student($student);
            $closed = $this->students->assignment($oldId);
            $assigned = $this->students->assignment($newId);
            if (
                $p['expires'] <= $this->clock->now()->getTimestamp() ||
                $current->personId->value !== $s->personId->value ||
                $closed->studentId->value !== $student->value || $assigned->studentId->value !== $student->value ||
                $this->ledger->verify($closed) !== $receipt['version'] ||
                $this->ledger->verify($assigned) !== $result['version'] ||
                $this->primary->verify($current) !== $selected['version'] ||
                $this->ledger->receipt($closed, $operation, $actor) !== $receipt ||
                $this->ledger->receipt($assigned, $newId, $actor) !== $result ||
                $this->primary->receipt($current, $primaryOperation, $actor) !== $selected
            ) {
                throw new ConcurrentModificationException('The program change no longer matches its reviewed outcome.');
            }
            $this->ledger->verifyReceiptOperation($operation);
            $this->ledger->verifyReceiptOperation($newId);
            $this->primary->verifyReceiptOperation($primaryOperation);
            return self::changeResult($receipt, $oldId, $newId);
        });
    }

    /**
     * The confirmed result of a reviewed program change, read back without recording anything.
     *
     * @return array<string,mixed>
     */
    public function changedResult(EntityId $student, #[\SensitiveParameter] string $token): array
    {
        $actor = $this->access->requirePermission('sis:registration:manage');
        [$oldId, $newId, $operation] = $this->changeReview($student, $token, $actor);
        return $this->transactions->run(function () use ($student, $oldId, $newId, $operation, $actor): array {
            [$s, $old] = $this->changeSubject($student, $oldId, $actor);
            return $this->acceptedChange($student, $s, $old, $oldId, $newId, $operation, $actor)
                ?? throw new RecordNotFoundException(trans('No confirmed program change matches this review.'));
        });
    }

    /** @return array{EntityId,EntityId,EntityId,array<string,mixed>} */
    private function changeReview(EntityId $student, #[\SensitiveParameter] string $token, EntityId $actor): array
    {
        try {
            if (strlen($token) > 100000) {
                throw new \InvalidArgumentException();
            }
            $p = json_decode($this->cipher->open($token), true, 8, JSON_THROW_ON_ERROR);
            if (
                !is_array($p) || count($p) !== 10 || ($p['purpose'] ?? null) !== 'student-program-change' ||
                ($p['student'] ?? null) !== $student->value || ($p['actor'] ?? null) !== $actor->value ||
                !is_int($p['expires'] ?? null) || !is_int($p['original_version'] ?? null) ||
                !is_int($p['primary_version'] ?? null) || !is_string($p['assignment_review'] ?? null)
            ) {
                throw new \InvalidArgumentException();
            }
            return [
                new EntityId($p['original_assignment_id']),
                new EntityId($p['assignment_id']),
                new EntityId($p['operation']),
                $p,
            ];
        } catch (\Throwable) {
            throw new ValidationException([
                ['field' => 'review_token', 'message' => 'Review this program change again.']
            ]);
        }
    }

    /** @return array{Student,StudentProgram} */
    private function changeSubject(EntityId $student, EntityId $oldId, EntityId $actor): array
    {
        $this->students->lock($student);
        $this->changeActor($actor);
        $s = $this->admissions->student($student);
        $this->activity->verify($s);
        $old = $this->students->assignment($oldId);
        if ($old->studentId->value !== $student->value) {
            throw new CorruptHistoryException();
        }
        return [$s, $old];
    }

    /** @return array<string,mixed>|null */
    private function acceptedChange(
        EntityId $student,
        Student $s,
        StudentProgram $old,
        EntityId $oldId,
        EntityId $newId,
        EntityId $operation,
        EntityId $actor,
    ): ?array {
        $primaryOperation = \Domain\Gradebook\ValueObject\PublishedGradeId::forVersion(
            $operation,
            'program.change.primary'
        );
        $receipt = $this->ledger->receipt($old, $operation, $actor);
        if ($receipt === null) {
            return null;
        }
        $this->changeActor($actor);
        $current = $this->admissions->student($student);
        $new = $this->students->assignment($newId);
        if (
            $current->personId->value !== $s->personId->value ||
            $new->studentId->value !== $student->value ||
            $this->ledger->receipt($this->students->assignment($oldId), $operation, $actor) !== $receipt ||
            ($this->ledger->receipt($new, $newId, $actor)['status'] ?? null) !== 'active' ||
            ($this->primary->receipt($current, $primaryOperation, $actor)['selection']['assignment_id'] ?? null)
                !== $newId->value
        ) {
            throw new CorruptHistoryException();
        }
        $this->ledger->verifyReceiptOperation($operation);
        $this->ledger->verifyReceiptOperation($newId);
        $this->primary->verifyReceiptOperation($primaryOperation);
        return self::changeResult($receipt, $oldId, $newId);
    }

    private function recordedPart(EntityId $id, EntityId $actor, EntityId $operation): ?StoredEvent
    {
        $events = $this->evidence->operationEvents($id);
        $stored = $events[0] ?? null;
        if (
            $stored === null || count($events) !== 1 || $stored->context->actor?->value !== $actor->value
            || $stored->context->correlation?->value !== $operation->value
        ) {
            return null;
        }
        if (
            $stored->operation?->value !== $id->value || $stored->context->origin !== 'command'
            || $stored->context->reason === null || $stored->context->effectiveAt === null
        ) {
            throw new CorruptHistoryException();
        }
        return $stored;
    }

    public function receipt(EntityId $student, EntityId $operation): ?array
    {
        $actor = $this->access->requirePermission('sis:registration:manage');
        return $this->transactions->run(function () use ($student, $operation, $actor): ?array {
            $this->students->lock($student);
            $this->changeActor($actor);
            if ($this->access->requirePermission('sis:student:read')->value !== $actor->value) {
                throw new AccessDeniedException();
            }
            $selectedStudent = $this->admissions->student($student);
            $stored = $this->recordedPart($operation, $actor, $operation);
            if (
                $stored === null || (!$stored->event instanceof StudentProgramWasReplaced
                    && !$stored->event instanceof StudentProgramWasAssigned)
            ) {
                return null;
            }
            $change = $stored->event instanceof StudentProgramWasReplaced;
            $first = new EntityId((string) $stored->event->aggregateId());
            $original = $this->students->assignment($first);
            if ($original->studentId->value !== $student->value) {
                return null;
            }
            $payload = $stored->event->payload();
            $id = $change ? new EntityId($payload['replacement_assignment_id']) : $first;
            $assigned = $change ? $this->recordedPart($id, $actor, $operation) : $stored;
            $target = $change ? $this->students->assignment($id) : $original;
            if (
                $assigned === null || !$assigned->event instanceof StudentProgramWasAssigned
                || (string) $assigned->event->aggregateId() !== $id->value
                || $assigned->event->payload()['decision_id'] !== $id->value
                || $payload['decision_id'] !== $operation->value || $target->studentId->value !== $student->value
                || $assigned->context->reason !== $stored->context->reason
                || ($this->ledger->receipt($target, $id, $actor)['status'] ?? null) !== 'active'
            ) {
                throw new CorruptHistoryException();
            }
            if ($change) {
                $primaryId = PublishedGradeId::forVersion($operation, 'program.change.primary');
                $primary = $this->recordedPart($primaryId, $actor, $operation);
                $selection = $this->primary->receipt($selectedStudent, $primaryId, $actor);
                if (
                    $primary === null || !$primary->event instanceof PrimaryProgramWasSelected
                    || (string) $primary->event->aggregateId() !== $student->value
                    || $primary->event->payload()['decision_id'] !== $primaryId->value
                    || $primary->context->reason !== $stored->context->reason
                    || ($this->ledger->receipt($original, $operation, $actor)['status'] ?? null) !== 'closed'
                    || ($selection['selection']['assignment_id'] ?? null) !== $id->value
                ) {
                    throw new CorruptHistoryException();
                }
            }
            $source = $assigned->event->payload()['source'];
            $this->audit->record($actor, 'student.program_assignment_receipt_read', $student);
            $this->changeActor($actor);
            if (
                $this->access->requirePermission('sis:student:read')->value !== $actor->value
                || $this->admissions->student($student)->personId->value !== $selectedStudent->personId->value
            ) {
                throw new AccessDeniedException();
            }
            $this->ledger->verifyReceiptOperation($operation);
            if ($change) {
                $this->ledger->verifyReceiptOperation($id);
                $this->primary->verifyReceiptOperation($primaryId);
            }
            return [
                'student_id' => $student->value,
                'person_id' => $selectedStudent->personId->value,
                'operation_id' => $operation->value,
                'action' => $change ? 'change' : 'assign',
                'from_assignment_id' => $change ? $first->value : null,
                'assignment_id' => $id->value,
                'program_id' => $target->programId->value,
                'entry_term_id' => $target->entryTermId->value,
                'program_code' => $source['program_code'],
                'program_title' => $source['program_title'],
                'entry_term_code' => $source['entry_term_code'],
                'effective_at' => $stored->context->effectiveAt->format(DATE_ATOM),
            ];
        });
    }

    private function changeActor(EntityId $actor): void
    {
        if ($this->access->requirePermission('sis:registration:manage')->value !== $actor->value) {
            throw new AccessDeniedException('The program-change actor changed.');
        }
    }

    /**
     * @param array<string,mixed> $receipt
     * @return array<string,mixed>
     */
    private static function changeResult(array $receipt, EntityId $old, EntityId $new): array
    {
        return ['operation_id' => $receipt['operation_id'], 'from_assignment_id' => $old->value,
            'assignment_id' => $new->value, 'status' => 'active', 'previous_status' => 'closed',
            'effective_at' => $receipt['effective_at']];
    }

    private function lock(EntityId $student, EntityId $program, EntityId $term, EntityId $actor): Student
    {
        $this->students->lock($student);
        $this->catalogs->lockTerm($term);
        $this->catalogs->lockProgram($program);
        if ($this->access->requirePermission("sis:registration:manage")->value !== $actor->value) {
            throw new AccessDeniedException("The program assignment actor changed.");
        }
        $s = $this->admissions->student($student);
        $this->activity->verify($s);
        $this->primary->verify($s);
        return $s;
    }
    /**
     * @throws JsonException
     */
    private function revision(Student $s): string
    {
        return hash(
            "sha256",
            json_encode(
                [
                    $s->id->value,
                    $s->personId->value,
                    $s->programId->value,
                    $s->entryTermId->value,
                    $s->active,
                ],
                JSON_THROW_ON_ERROR,
            ),
        );
    }
    /**
     * @param Student $s
     * @param array<string,mixed> $source
     * @return string
     * @throws JsonException
     * @throws TypeException
     */
    private function context(Student $s, array $source): string
    {
        return hash(
            "sha256",
            json_encode(
                [
                    $this->revision($s),
                    $this->primary->verify($s),
                    $this->activity->verify($s),
                    $source,
                    $this->clock->now()->format("Y-m-d"),
                ],
                JSON_THROW_ON_ERROR,
            ),
        );
    }
}
