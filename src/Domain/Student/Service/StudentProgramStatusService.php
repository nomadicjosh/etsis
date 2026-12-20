<?php

declare(strict_types=1);

namespace Domain\Student\Service;

use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Service\MessageCipher;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StudentRecordRepository;
use Domain\Student\Student;
use Domain\Student\StudentProgram;
use Domain\Student\ValueObject\StudentProgramStatusSchema;

use function Codefy\Framework\Helpers\trans;

final readonly class StudentProgramStatusService
{
    public function __construct(
        private StudentRecordRepository $students,
        private AdmissionsRepository $admissions,
        private StudentProgramStatusLedger $ledger,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private MessageCipher $cipher,
        private Clock $clock,
        private StudentPrimaryProgramLedger $primaryPrograms,
        private \Domain\Graduation\Service\GraduationReader $graduation,
    ) {
    }

    /** @return array<string,mixed> */
    public function review(
        EntityId $student,
        EntityId $id,
        bool $active,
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
            $id,
            $active,
            $revision,
            $reason,
            $actor,
        ): array {
            [$s, $p] = $this->lock($student, $id, $actor);
            $this->primaryPrograms->verify($s);
            if (!hash_equals($this->revision($p), $revision)) {
                throw new ConcurrentModificationException(
                    "The program assignment changed. Reload it before reviewing.",
                );
            }
            $status = $active ? "active" : "closed";
            $this->allowed($s, $p, $status);
            $version = $this->ledger->verify($p);
            $operation = EntityId::generate();
            $token = $this->cipher->seal(
                json_encode(
                    [
                        "purpose" => "student-program-status.v1",
                        "student" => $student->value,
                        "assignment" => $id->value,
                        "actor" => $actor->value,
                        "operation" => $operation->value,
                        "status" => $status,
                        "reason" => trim($reason),
                        "context" => $this->context($s, $p, $version),
                        "expires" => $this->clock->now()->getTimestamp() + 1200,
                    ],
                    JSON_THROW_ON_ERROR,
                ),
            );
            return [
                "student_id" => $student->value,
                "person_id" => $s->personId->value,
                "assignment_id" => $id->value,
                "operation_id" => $operation->value,
                "version" => $version,
                "before" => $p->status,
                "after" => $status,
                "program" => $this->students->program($p->programId),
                "entry_term" => $this->students->term($p->entryTermId),
                "review_token" => $token,
                "effective_on" => $this->clock->now()->format("Y-m-d"),
                "earlier_history_unknown" => true,
            ];
        });
    }
    /** @return array<string,mixed> */
    public function commit(EntityId $student, EntityId $id, #[\SensitiveParameter] string $token): array
    {
        $actor = $this->access->requirePermission("sis:registration:manage");
        [$operation, $p] = $this->reviewed($student, $id, $token, $actor);
        return $this->transactions->run(function () use ($student, $id, $actor, $operation, $p): array {
            [$s, $assignment] = $this->lock($student, $id, $actor);
            $receipt = $this->accepted($student, $s, $assignment, $operation, $actor);
            if ($receipt !== null) {
                return $receipt;
            }
            $primaryVersion = $this->primaryPrograms->verify($s);
            $version = $this->ledger->verify($assignment);
            if (
                $p["expires"] < $this->clock->now()->getTimestamp() ||
                !hash_equals($p["context"], $this->context($s, $assignment, $version))
            ) {
                throw new ConcurrentModificationException(
                    "The program review expired or its context changed. Review it again.",
                );
            }
            $this->allowed($s, $assignment, $p["status"]);
            $result = $this->ledger->change($assignment, $p["status"], $operation, $actor, $p["reason"]);
            $this->audit->record(
                $actor,
                $p["status"] === "active" ? "student.program_reopened" : "student.program_closed",
                $student,
            );
            [$current, $pursuit] = $this->checkReceipt($s, $assignment, $actor, $operation, $result);
            if (
                $p["expires"] < $this->clock->now()->getTimestamp() ||
                $this->ledger->verify($pursuit) !== $result['version'] ||
                $this->primaryPrograms->verify($current) !== $primaryVersion
            ) {
                throw new ConcurrentModificationException("The program decision changed. Review it again.");
            }
            return $result + ["student_id" => $student->value, "person_id" => $s->personId->value];
        });
    }

    /**
     * The confirmed result of a reviewed status decision, read back without recording anything.
     *
     * @return array<string,mixed>
     */
    public function changed(EntityId $student, EntityId $id, #[\SensitiveParameter] string $token): array
    {
        $actor = $this->access->requirePermission("sis:registration:manage");
        [$operation] = $this->reviewed($student, $id, $token, $actor);
        return $this->transactions->run(function () use ($student, $id, $actor, $operation): array {
            [$s, $assignment] = $this->lock($student, $id, $actor);
            return $this->accepted($student, $s, $assignment, $operation, $actor)
                ?? throw new RecordNotFoundException(trans("No confirmed program decision matches this review."));
        });
    }

    /** @return array{EntityId,array<string,mixed>} */
    private function reviewed(
        EntityId $student,
        EntityId $id,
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
                ($p["purpose"] ?? null) !== "student-program-status.v1" ||
                ($p["student"] ?? null) !== $student->value ||
                ($p["assignment"] ?? null) !== $id->value ||
                ($p["actor"] ?? null) !== $actor->value ||
                !in_array($p["status"] ?? null, ["active", "closed"], true) ||
                !is_string($p["reason"] ?? null) ||
                !is_string($p["context"] ?? null) ||
                !is_int($p["expires"] ?? null) ||
                !is_string($p["operation"] ?? null)
            ) {
                throw new \InvalidArgumentException();
            }
            return [new EntityId($p["operation"]), $p];
        } catch (\Throwable) {
            throw new ValidationException([
                ["field" => "review_token", "message" => "Review this program decision again."],
            ]);
        }
    }

    /** @return array<string,mixed>|null */
    private function accepted(
        EntityId $student,
        Student $s,
        StudentProgram $assignment,
        EntityId $operation,
        EntityId $actor,
    ): ?array {
        $receipt = $this->ledger->statusReceipt($assignment, $operation, $actor);
        return $receipt === null
        ? null
        : $receipt + ["student_id" => $student->value, "person_id" => $s->personId->value];
    }

    public function receipt(EntityId $student, EntityId $id, EntityId $operation): ?array
    {
        $actor = $this->access->requirePermission('sis:registration:manage');
        return $this->transactions->run(function () use ($student, $id, $operation, $actor): ?array {
            [$s, $assignment] = $this->lock($student, $id, $actor);
            if ($this->access->requirePermission('sis:student:read')->value !== $actor->value) {
                throw new AccessDeniedException();
            }
            $saved = $this->ledger->statusReceipt($assignment, $operation, $actor);
            if ($saved === null) {
                return null;
            }
            $this->audit->record($actor, 'student.program_status_receipt_read', $student);
            if ($this->access->requirePermission('sis:student:read')->value !== $actor->value) {
                throw new AccessDeniedException();
            }
            $this->checkReceipt($s, $assignment, $actor, $operation, $saved);
            return $saved + ['student_id' => $student->value, 'person_id' => $s->personId->value];
        });
    }

    /** @return array{Student,StudentProgram} */
    private function checkReceipt(
        Student $student,
        StudentProgram $assignment,
        EntityId $actor,
        EntityId $operation,
        array $expected,
    ): array {
        [$current, $pursuit] = $this->lock($student->id, $assignment->id, $actor);
        if ($current->personId->value !== $student->personId->value) {
            throw new AccessDeniedException();
        }
        if ($this->ledger->statusReceipt($pursuit, $operation, $actor) !== $expected) {
            throw new ConcurrentModificationException("The recorded program status changed.");
        }
        return [$current, $pursuit];
    }

    /** @return array<string,mixed> */
    public function history(EntityId $student, EntityId $id, ?string $cursor = null): array
    {
        $actor = $this->access->requirePermission("sis:registration:manage");
        return $this->transactions->run(function () use ($student, $id, $cursor, $actor): array {
            [$before] = $this->lock($student, $id, $actor);
            $this->audit->record($actor, "student.program_status_history_read", $id);
            [$s, $p] = $this->lock($student, $id, $actor);
            if ($s->personId->value !== $before->personId->value) {
                throw new AccessDeniedException();
            }
            $primary = $this->primaryPrograms->documentContext(
                $s,
                new \Domain\Shared\EventSourcing\HistoryReadBudget()
            );
            $page = $this->ledger->timeline($p, $cursor);
            $program = $this->students->program($p->programId);
            $term = $this->students->term($p->entryTermId);
            if ($this->access->requirePermission("sis:registration:manage")->value !== $actor->value) {
                throw new AccessDeniedException("The program decision actor changed.");
            }
            return $page + [
                "student_id" => $student->value,
                "person_id" => $s->personId->value,
                "today" => $this->clock->now()->format("Y-m-d"),
                "current_assignment" => [
                    "assignment_id" => $id->value,
                    "program_id" => $p->programId->value,
                    "entry_term_id" => $p->entryTermId->value,
                    "program_code" => $program["code"],
                    "program_title" => $program["title"],
                    "entry_term_code" => $term["code"],
                    "status" => $p->status,
                    "revision" => $this->revision($p),
                    "is_primary" => $primary["assignment_id"] === $id->value,
                ],
            ];
        });
    }
    /** @return array{Student,StudentProgram} */
    private function lock(EntityId $student, EntityId $id, EntityId $actor): array
    {
        $this->students->lock($student);
        if ($this->access->requirePermission("sis:registration:manage")->value !== $actor->value) {
            throw new AccessDeniedException("The program decision actor changed.");
        }
        $p = $this->students->assignment($id);
        if ($p->studentId->value !== $student->value) {
            throw new RecordNotFoundException("Program assignment not found.");
        }
        $s = $this->admissions->student($student);
        return [$s, $p];
    }
    private function allowed(Student $student, StudentProgram $p, string $status): void
    {
        if (
            $status === 'active' && $this->graduation->load(
                $student->id,
                $p->id,
                new \Domain\Shared\EventSourcing\HistoryReadBudget()
            )->state()['credential'] !== null
        ) {
            throw new ValidationException([['field' => 'status',
                'message' => 'Revoke the credential through the authorized graduation workflow '
                    . 'before reopening its pursuit.']]);
        }
        if ($p->status === $status) {
            throw new ValidationException([
                ["field" => "active", "message" => "This assignment already has the selected status."],
            ]);
        }
        if ($status === "closed" && $p->programId->value === $student->programId->value) {
            throw new ValidationException([
                [
                    "field" => "active",
                    "message" => "Choose another primary program before closing this assignment.",
                ],
            ]);
        }
        if ($status === "active") {
            $this->ledger->assertNoActiveProgram($student->id, $p->programId, $p->id);
        }
    }
    private function revision(StudentProgram $p): string
    {
        return hash(
            "sha256",
            json_encode(
                [
                    $p->id->value,
                    $p->studentId->value,
                    $p->programId->value,
                    $p->entryTermId->value,
                    $p->status,
                ],
                JSON_THROW_ON_ERROR,
            ),
        );
    }
    private function context(Student $student, StudentProgram $p, int $version): string
    {
        return hash(
            "sha256",
            json_encode(
                [
                    StudentProgramStatusSchema::facts($p),
                    $version,
                    $student->personId->value,
                    $student->programId->value,
                    $student->entryTermId->value,
                    $student->active,
                    $this->clock->now()->format("Y-m-d"),
                ],
                JSON_THROW_ON_ERROR,
            ),
        );
    }
}
