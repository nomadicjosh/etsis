<?php

declare(strict_types=1);

namespace Domain\Student\Service;

use Domain\Audit\Repository\AuditTrail;
use Domain\Catalog\Repository\CatalogYearRepository;
use Domain\Catalog\Service\PublishedProgramReader;
use Domain\Communications\Service\MessageCipher;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StudentRecordRepository;
use Domain\Student\StudentProgram;

use function Codefy\Framework\Helpers\trans;

/** Registrar cohort maintenance. Requirements and specializations retain their separate selections. */
final readonly class StudentCatalogService
{
    public function __construct(
        private CatalogYearRepository $catalogs,
        private StudentRecordRepository $records,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private MessageCipher $cipher,
        private StudentProgramStatusLedger $programs,
        private PublishedProgramReader $publications,
        private ReviewProof $reviews,
    ) {
    }

    private function authorize(?EntityId $expected = null): EntityId
    {
        $actor = $this->access->requirePermission("sis:registration:manage");
        if ($expected !== null && $actor->value !== $expected->value) {
            throw new AccessDeniedException("The cohort reviewer changed.");
        }
        return $actor;
    }

    /** @return array<string,mixed> */
    public function view(EntityId $student, EntityId $assignment): array
    {
        $actor = $this->authorize();
        return $this->transactions->run(function () use ($student, $assignment, $actor): array {
            $p = $this->lock($student, $assignment, $actor);
            $context = $this->programs->cohortContext($p);
            $catalog = $context["catalog"];
            if ($catalog === null) {
                $program = $this->records->program($p->programId);
            } else {
                $program = [
                    "id" => $p->programId->value,
                    "code" => $catalog["program_code"],
                    "title" => $catalog["program_title"],
                ];
            }
            $entryTerm = $this->records->term($p->entryTermId);
            $this->authorize($actor);
            return [
                "student_id" => $student->value,
                "assignment_id" => $assignment->value,
                "program" => $program,
                "entry_term" => $entryTerm,
                "status" => $p->status,
                "version" => $context["binding"]["version"] ?? -1,
                "stream_version" => $context["stream_version"],
                "current" => $context["catalog"],
                "history_recorded" => $context["history_recorded"],
                "earlier_history_unknown" => $context["earlier_history_unknown"],
            ];
        });
    }

    /** @return array<string,mixed> */
    public function choices(EntityId $student, EntityId $assignment, ?EntityId $after = null): array
    {
        $actor = $this->authorize();
        return $this->transactions->run(function () use ($student, $assignment, $after, $actor): array {
            $p = $this->lock($student, $assignment, $actor);
            $this->active($p);
            $this->programs->verify($p);
            $rows = $this->catalogs->releases($p->programId, $after, true);
            $checked = $after === null ? $rows : [...$rows, $this->catalogs->release($after)];
            foreach ($checked as $release) {
                if ($release['program_id'] !== $p->programId->value || !$release['published']) {
                    throw new RecordNotFoundException();
                }
            }
            $publications = $this->publications->versions(
                $p->programId,
                array_column($checked, 'year_id', 'id'),
                new HistoryReadBudget(),
            );
            $items = [];
            foreach ($checked as $release) {
                $snapshot = StudentProgramStatusLedger::catalogSnapshot($release);
                $this->verifyPublication($snapshot, $publications[$release['id']] ?? null);
                $items[] = $snapshot;
            }
            $this->authorize($actor);
            return [
                "student_id" => $student->value,
                "assignment_id" => $assignment->value,
                "program_id" => $p->programId->value,
                "after" => $after?->value,
                "items" => array_slice($items, 0, min(50, count($rows))),
                "next_after" => count($rows) > 50 ? $rows[49]["id"] : null,
            ];
        });
    }

    /** @return array<string,mixed> */
    public function review(
        EntityId $student,
        EntityId $assignment,
        EntityId $catalog,
        int $version,
        #[\SensitiveParameter] string $reason,
    ): array {
        $actor = $this->authorize();
        $reason = $this->reason($reason);
        return $this->transactions->run(function () use (
            $student,
            $assignment,
            $catalog,
            $version,
            $reason,
            $actor,
        ): array {
            $p = $this->lock($student, $assignment, $actor);
            $context = $this->context($p, $catalog, $version, $reason);
            $operation = EntityId::generate();
            $revision = self::revision($context);
            $this->audit->record($actor, "student.catalog_change_reviewed", $assignment);
            $this->authorize($actor);
            return [
                "student_id" => $student->value,
                "assignment_id" => $assignment->value,
                "stream_version" => $context["stream_version"],
                "operation_id" => $operation->value,
                "version" => $version,
                "before" => $context["before"],
                "after" => $context["after"],
                "earlier_history_unknown" => $context["earlier_history_unknown"],
                "review_token" => $this->reviews->issue(
                    "student.cohort",
                    "change",
                    $assignment,
                    $actor,
                    $operation,
                    $revision,
                ),
            ];
        });
    }

    /** @return array<string,mixed> */
    public function commit(
        EntityId $student,
        EntityId $assignment,
        EntityId $catalog,
        EntityId $operation,
        int $version,
        #[\SensitiveParameter] string $reason,
        #[\SensitiveParameter] string $reviewToken,
    ): array {
        $actor = $this->authorize();
        $reason = $this->reason($reason);
        return $this->transactions->run(function () use (
            $student,
            $assignment,
            $catalog,
            $operation,
            $version,
            $reason,
            $reviewToken,
            $actor,
        ): array {
            $p = $this->lock($student, $assignment, $actor);
            $accepted = $this->accepted(
                $p,
                $student,
                $assignment,
                $catalog,
                $operation,
                $version,
                $reason,
                $reviewToken,
                $actor,
            );
            if ($accepted !== null) {
                return $accepted;
            }
            $context = $this->context($p, $catalog, $version, $reason);
            $revision = self::revision($context);
            $this->reviews->validate(
                $reviewToken,
                "student.cohort",
                "change",
                $assignment,
                $actor,
                $operation,
                $revision,
            );
            $result = $this->programs->changeCohort(
                $p,
                $context["after"],
                $operation,
                $actor,
                $reason,
                $context["stream_version"],
                $context["binding_version"],
            );
            $this->catalogs->record(
                $operation,
                $assignment,
                $actor,
                $context["before"] === null ? null : new EntityId($context["before"]["catalog_id"]),
                $catalog,
                $this->cipher->seal(
                    json_encode(
                        ["version" => $version, "note" => $reason, "review_revision" => $revision],
                        JSON_THROW_ON_ERROR,
                    ),
                ),
                $result["effective_at"],
            );
            $recorded = $this->catalogs->action($operation);
            if ($recorded === null) {
                throw new CorruptHistoryException();
            }
            $this->audit->record($actor, "student.catalog_changed", $assignment);
            $this->programs->verify($p);
            if ($this->catalogs->action($operation) !== $recorded) {
                throw new CorruptHistoryException();
            }
            $this->programs->verifyReceiptOperation($operation);
            $this->authorize($actor);
            $this->reviews->validate(
                $reviewToken,
                "student.cohort",
                "change",
                $assignment,
                $actor,
                $operation,
                $revision,
            );
            return $result + ["student_id" => $student->value];
        });
    }

    /**
     * The confirmed result of a cohort decision, read back without recording anything.
     *
     * @return array<string,mixed>
     */
    public function committed(
        EntityId $student,
        EntityId $assignment,
        EntityId $catalog,
        EntityId $operation,
        int $version,
        #[\SensitiveParameter] string $reason,
        #[\SensitiveParameter] string $reviewToken,
    ): array {
        $actor = $this->authorize();
        $reason = $this->reason($reason);
        return $this->transactions->run(function () use (
            $student,
            $assignment,
            $catalog,
            $operation,
            $version,
            $reason,
            $reviewToken,
            $actor,
        ): array {
            return $this->accepted(
                $this->lock($student, $assignment, $actor),
                $student,
                $assignment,
                $catalog,
                $operation,
                $version,
                $reason,
                $reviewToken,
                $actor,
            ) ?? throw new RecordNotFoundException(trans("No confirmed catalog decision matches this review."));
        });
    }

    /** @return array<string,mixed>|null */
    private function accepted(
        StudentProgram $p,
        EntityId $student,
        EntityId $assignment,
        EntityId $catalog,
        EntityId $operation,
        int $version,
        #[\SensitiveParameter] string $reason,
        #[\SensitiveParameter] string $reviewToken,
        EntityId $actor,
    ): ?array {
        $previous = $this->catalogs->action($operation);
        if ($previous === null) {
            return null;
        }
        $receipt =
        $previous["encrypted_note"] === null
        ? null
        : json_decode(
            $this->cipher->open($previous["encrypted_note"]),
            true,
            16,
            JSON_THROW_ON_ERROR,
        );
        if (
            $previous["assignment_id"] !== $assignment->value ||
            $previous["actor_id"] !== $actor->value ||
            $previous["catalog_id"] !== $catalog->value ||
            !is_array($receipt) ||
            ($receipt["version"] ?? null) !== $version ||
            ($receipt["note"] ?? null) !== $reason ||
            !is_string($receipt["review_revision"] ?? null)
        ) {
            throw new ConcurrentModificationException(
                "The cohort operation belongs to another decision.",
            );
        }
        $this->reviews->validate(
            $reviewToken,
            "student.cohort",
            "change",
            $assignment,
            $actor,
            $operation,
            $receipt["review_revision"],
            accepted: true,
        );
        $result = $this->programs->cohortReceipt(
            $p,
            $operation,
            $actor,
            $reason,
            $previous['previous_catalog_id'],
        );
        if (
            ($result["catalog"]["catalog_id"] ?? null) !== $catalog->value ||
            ($result["binding_version"] ?? null) !== $version + 1
        ) {
            throw new CorruptHistoryException();
        }
        $this->authorize($actor);
        return $result + ["student_id" => $student->value];
    }

    public function receipt(EntityId $student, EntityId $assignment, EntityId $operation): ?array
    {
        $actor = $this->authorize();
        return $this->transactions->run(function () use ($student, $assignment, $operation, $actor): ?array {
            $p = $this->lock($student, $assignment, $actor);
            if ($this->access->requirePermission('sis:student:read')->value !== $actor->value) {
                throw new AccessDeniedException();
            }
            $row = $this->catalogs->action($operation);
            if (
                $row === null || $row['assignment_id'] !== $assignment->value || $row['actor_id'] !== $actor->value
                || $row['encrypted_note'] === null
            ) {
                return null;
            }
            $details = json_decode($this->cipher->open($row['encrypted_note']), true, 16, JSON_THROW_ON_ERROR);
            if (!is_array($details) || !isset($details['review_revision'])) {
                return null;
            }
            if (
                !is_string($details['review_revision']) || !preg_match('/^[a-f0-9]{64}$/D', $details['review_revision'])
                || !is_string($details['note'] ?? null) || !is_int($details['version'] ?? null)
            ) {
                throw new CorruptHistoryException();
            }
            $saved = $this->programs->cohortReceipt(
                $p,
                $operation,
                $actor,
                $details['note'],
                $row['previous_catalog_id'],
            );
            if (
                $saved['binding_version'] !== $details['version'] + 1
                || $saved['catalog']['catalog_id'] !== $row['catalog_id']
                || $saved['catalog']['program_id'] !== $p->programId->value
            ) {
                throw new CorruptHistoryException();
            }
            $this->audit->record($actor, 'student.catalog_receipt_read', $assignment);
            $this->authorize($actor);
            if ($this->access->requirePermission('sis:student:read')->value !== $actor->value) {
                throw new AccessDeniedException();
            }
            $current = $this->records->assignment($assignment);
            if (
                $current->studentId->value !== $student->value || $current->programId->value !== $p->programId->value
                || $this->catalogs->action($operation) !== $row
            ) {
                throw new CorruptHistoryException();
            }
            $this->programs->verifyReceiptOperation($operation);
            return $saved + ['student_id' => $student->value];
        });
    }

    /** @return array<string,mixed> */
    public function history(
        EntityId $student,
        EntityId $assignment,
        ?string $cursor = null,
        ?EntityId $after = null,
    ): array {
        $actor = $this->authorize();
        return $this->transactions->run(function () use (
            $student,
            $assignment,
            $cursor,
            $after,
            $actor,
        ): array {
            $p = $this->lock($student, $assignment, $actor);
            $page = $this->programs->timeline($p, $cursor);
            $items = array_values(
                array_filter($page["items"], static fn(array $item): bool => $item["kind"] === "cohort"),
            );
            // Preserve earlier encrypted receipts in place. Never promote them to reconstructed events.
            $rows = $this->catalogs->history($assignment, $after);
            $more = count($rows) > 50;
            $rows = array_slice($rows, 0, 50);
            $receipts = [];
            foreach ($rows as $row) {
                $note =
                    $row["encrypted_note"] === null
                        ? null
                        : json_decode(
                            $this->cipher->open($row["encrypted_note"]),
                            true,
                            16,
                            JSON_THROW_ON_ERROR,
                        );
                if (is_array($note) && isset($note["review_revision"])) {
                    continue;
                }
                $receipts[] = [
                    "year_code" => $row["year_code"],
                    "catalog_revision" => (int) $row["catalog_revision"],
                    "recorded_at" => $row["created_at"],
                ];
            }
            $this->audit->record($actor, "student.catalog_history_read", $assignment);
            $this->authorize($actor);
            return [
                "student_id" => $student->value,
                "assignment_id" => $assignment->value,
                "program_id" => $p->programId->value,
                "stream_version" => $page["version"],
                "items" => $items,
                "next_cursor" => $page["next_cursor"],
                "earlier_receipts" => $receipts,
                "next_after" => $more ? $rows[49]["id"] : null,
            ];
        });
    }

    private function lock(EntityId $student, EntityId $assignment, EntityId $actor): StudentProgram
    {
        $this->records->lock($student);
        $this->authorize($actor);
        $p = $this->records->assignment($assignment);
        if ($p->studentId->value !== $student->value) {
            throw new RecordNotFoundException("Student program not found.");
        }
        $this->catalogs->lockProgram($p->programId);
        $this->authorize($actor);
        return $p;
    }
    private function active(StudentProgram $p): void
    {
        if ($p->status !== "active") {
            throw new ValidationException([
                [
                    "field" => "catalog_id",
                    "message" => "This pursuit is closed. Its cohort history remains available.",
                ],
            ]);
        }
    }
    private function reason(#[\SensitiveParameter] string $reason): string
    {
        $reason = trim($reason);
        if (
            !mb_check_encoding($reason, "UTF-8") ||
            $reason === "" ||
            mb_strlen($reason) > 1000 ||
            preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $reason)
        ) {
            throw new ValidationException([
                ["field" => "note", "message" => "Enter a registrar reason of up to 1,000 characters."],
            ]);
        }
        return $reason;
    }
    /** @return array<string,mixed> */
    private function context(StudentProgram $p, EntityId $catalog, int $version, string $reason): array
    {
        $this->active($p);
        $budget = new HistoryReadBudget();
        $before = $this->programs->cohortContext($p, $budget);
        if (($before["binding"]["version"] ?? -1) !== $version) {
            throw new ConcurrentModificationException("The assigned cohort changed. Review it again.");
        }
        $release = $this->catalogs->release($catalog);
        if (
            $release["program_id"] !== $p->programId->value ||
            !$release["published"] ||
            ($before["catalog"]["catalog_id"] ?? null) === $catalog->value
        ) {
            throw new ValidationException([
                [
                    "field" => "catalog_id",
                    "message" => "Choose a different published curriculum for this program.",
                ],
            ]);
        }
        $publication = $this->publications->version(
            $p->programId,
            new EntityId($release["year_id"]),
            $catalog,
            $budget,
        );
        $after = StudentProgramStatusLedger::catalogSnapshot($release);
        $this->verifyPublication($after, $publication);
        return [
            "student_id" => $p->studentId->value,
            "assignment_id" => $p->id->value,
            "status" => $p->status,
            "entry_term_id" => $p->entryTermId->value,
            "stream_version" => $before["stream_version"],
            "binding_version" => $version,
            "before" => $before["catalog"],
            "after" => $after,
            "publication_version" => $publication["stream_version"] ?? null,
            "earlier_history_unknown" => $before["earlier_history_unknown"],
            "reason" => $reason,
        ];
    }

    private function verifyPublication(array $snapshot, ?array $publication): void
    {
        if (
            $publication !== null
            && ($publication['catalog_revision'] !== $snapshot['revision']
                || $publication['academic_year_code'] !== $snapshot['year_code']
                || $publication['definition']['code'] !== $snapshot['program_code']
                || $publication['definition']['title'] !== $snapshot['program_title'])
        ) {
            throw new CorruptHistoryException();
        }
    }
    /** @param array<string,mixed> $context */
    public static function revision(#[\SensitiveParameter] array $context): string
    {
        return hash("sha256", json_encode($context, JSON_THROW_ON_ERROR));
    }
}
