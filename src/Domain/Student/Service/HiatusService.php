<?php

declare(strict_types=1);

namespace Domain\Student\Service;

use DateTimeImmutable;
use DateTimeZone;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Service\MessageCipher;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\HiatusRepository;
use Domain\Student\StudentHiatus;
use Domain\Student\ValueObject\HiatusImpact;

final readonly class HiatusService
{
    public function __construct(
        private HiatusRepository $repository,
        private AdmissionsRepository $admissions,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private MessageCipher $cipher,
        private Clock $clock,
        private HiatusLedger $ledger,
    ) {
    }

    public function create(
        StudentHiatus $hiatus,
        #[\SensitiveParameter] string $comment,
        ?HiatusImpact $impact = null,
    ): void {
        $actor = $this->access->requirePermission("sis:registration:manage");
        $request = $this->creationRequest($hiatus, $comment, $impact);
        if ($hiatus->voided || $hiatus->version !== 0) {
            throw new ValidationException([
                [
                    "field" => "code",
                    "message" => "Create a new, unmodified hiatus record.",
                ],
            ]);
        }
        $this->transactions->run(function () use (
            $hiatus,
            $actor,
            $request,
            $impact,
        ): void {
            $this->repository->lockStudent($hiatus->studentId);
            $this->admissions->student($hiatus->studentId);
            if (($existing = $this->repository->find($hiatus->id)) !== null) {
                $this->forStudent($hiatus->studentId, $hiatus->id);
                if (
                    !$this->repeated(
                        $hiatus->id,
                        $hiatus->id,
                        $actor,
                        "created",
                        $request,
                    )
                ) {
                    throw new ConcurrentModificationException(
                        "The hiatus operation already belongs to another request.",
                    );
                }
                return;
            }
            $this->noOverlap($hiatus);
            $this->authorize($actor);
            $journal = $this->ledger->record(
                null,
                $hiatus,
                $hiatus->id,
                $actor,
                "created",
                $request,
                $impact?->result,
            );
            $this->repository->add($hiatus);
            $this->repository->markHistory($hiatus->id, $journal["position"]);
            $this->record(
                $hiatus->id,
                $hiatus,
                $actor,
                "created",
                $request,
                null,
                $impact?->result,
                $journal["confirmed_at"],
            );
            $this->authorize($actor);
        });
    }

    /** @return array<string, mixed> */
    /**
     * The impact a creation recorded for this hiatus and request, as the creation's retry check
     * accepts it. Records nothing; an unrecorded creation is not found.
     *
     * @return array<string, mixed>|null
     */
    public function recordedImpact(
        StudentHiatus $hiatus,
        #[\SensitiveParameter] string $comment,
        ?HiatusImpact $impact = null,
    ): ?array {
        $actor = $this->access->requirePermission("sis:registration:manage");
        $request = $this->creationRequest($hiatus, $comment, $impact);
        return $this->transactions->run(function () use ($hiatus, $actor, $request): ?array {
            $this->repository->lockStudent($hiatus->studentId);
            $this->admissions->student($hiatus->studentId);
            $this->forStudent($hiatus->studentId, $hiatus->id);
            if (!$this->repeated($hiatus->id, $hiatus->id, $actor, "created", $request)) {
                throw new RecordNotFoundException("Hiatus record not found.");
            }
            $initial = $this->repository->action($hiatus->id)
                ?? throw new RecordNotFoundException("Hiatus record not found.");
            return $this->payload($initial)["impact_result"] ?? null;
        });
    }

    /** @return array<string, mixed> */
    private function creationRequest(
        StudentHiatus $hiatus,
        #[\SensitiveParameter] string $comment,
        ?HiatusImpact $impact,
    ): array {
        $request = [
            "code" => $hiatus->code->value,
            "starts_on" => $hiatus->dates->start->format("Y-m-d"),
            "ends_on" => $hiatus->dates->end?->format("Y-m-d"),
            "note" => $this->note($comment),
        ];
        if ($impact !== null) {
            $request["impact"] = $impact->request();
        }
        return $request;
    }

    public function page(EntityId $studentId, ?EntityId $after = null): array
    {
        $actor = $this->access->requirePermission("sis:registration:manage");
        return $this->transactions->run(function () use ($studentId, $after, $actor): array {
            $this->repository->lockStudent($studentId);
            $student = $this->admissions->student($studentId);
            $person = $this->admissions->person($student->personId);
            $rows = $this->caseRows($studentId, $after);
            $this->audit->record($actor, "student.hiatus_list_read", $studentId);
            $this->authorize($actor);
            $current = $this->admissions->student($studentId);
            $profile = $this->admissions->person($current->personId);
            if (
                $current->personId->value !== $student->personId->value ||
                $profile->givenName !== $person->givenName || $profile->familyName !== $person->familyName ||
                $profile->institutionalId->value !== $person->institutionalId->value ||
                $this->caseRows($studentId, $after) !== $rows
            ) {
                throw new ConcurrentModificationException("The saved hiatus list changed.");
            }
            $now = $this->clock->now();
            return [
                "after" => $after?->value,
                "student" => [
                    "id" => $studentId->value,
                    "given_name" => $profile->givenName,
                    "family_name" => $profile->familyName,
                    "institutional_id" => $profile->institutionalId->value,
                ],
                "today" => $now->format("Y-m-d"),
                "timezone" => $now->getTimezone()->getName(),
                "items" => array_slice($rows, 0, 50),
                "next_after" => count($rows) > 50 ? $rows[49]["id"] : null,
            ];
        });
    }

    private function caseRows(EntityId $student, ?EntityId $after): array
    {
        return array_map($this->describe(...), $this->repository->page($student, $after, 51));
    }

    /** @return array<string, mixed> */
    public function view(EntityId $student, EntityId $id): array
    {
        $actor = $this->access->requirePermission("sis:registration:manage");
        return $this->transactions->run(function () use ($student, $id, $actor): array {
            $this->repository->lockStudent($student);
            $this->repository->lock($id);
            $person = $this->admissions->student($student)->personId;
            $hiatus = $this->forStudent($student, $id);
            $initial = $this->repository->action($id) ??
                throw new RecordNotFoundException("Hiatus comment not found.");
            $returned = $this->repository->returned($id);
            $status = $this->ledger->verify($hiatus);
            $this->audit->record($actor, "student.hiatus_read", $id);
            $current = $this->checkRead($student, $id, $person, $actor, $hiatus, $status);
            if ($this->repository->action($id) !== $initial || $this->repository->returned($id) !== $returned) {
                throw new ConcurrentModificationException("The saved hiatus evidence changed.");
            }
            $tracked = $this->ledger->evidencePage($current, $returned === null ? [$initial] : [$initial, $returned]);
            foreach ($tracked as $operation => $verified) {
                if ($verified) {
                    $this->ledger->verifyReceiptOperation(new EntityId($operation));
                }
            }
            $data = $this->payload($initial);
            return $this->describe($current) + [
                "history_tracked" => $status["tracked"],
                "comment" => $data["request"]["note"],
                "created_at" => $initial["created_at"],
                "impact" => $data["impact_result"] ?? null,
                "return_operation_id" => $returned["id"] ?? null,
            ];
        });
    }

    public function end(
        EntityId $student,
        EntityId $id,
        EntityId $operation,
        DateTimeImmutable $on,
        string $revision,
        #[\SensitiveParameter] string $reason,
    ): void {
        $this->amend(
            $student,
            $id,
            $operation,
            "end_changed",
            [
                "ends_on" => $on->format("Y-m-d"),
                "revision" => $revision,
                "note" => $this->note($reason),
            ],
            $on,
        );
    }

    public function void(
        EntityId $student,
        EntityId $id,
        EntityId $operation,
        string $revision,
        #[\SensitiveParameter] string $reason,
    ): void {
        $this->amend(
            $student,
            $id,
            $operation,
            "voided",
            ["revision" => $revision, "note" => $this->note($reason)],
            null,
        );
    }

    /** @param array<string, mixed> $request */
    private function amend(
        EntityId $student,
        EntityId $id,
        EntityId $operation,
        string $action,
        #[\SensitiveParameter] array $request,
        ?DateTimeImmutable $on,
    ): void {
        $actor = $this->access->requirePermission("sis:registration:manage");
        $this->transactions->run(function () use (
            $student,
            $id,
            $operation,
            $action,
            $request,
            $on,
            $actor,
        ): void {
            $this->repository->lockStudent($student);
            $this->repository->lock($id);
            $current = $this->forStudent($student, $id);
            if ($this->repeated($operation, $id, $actor, $action, $request)) {
                return;
            }
            if (!hash_equals($current->revision(), $request["revision"])) {
                throw new ConcurrentModificationException(
                    "Reload the hiatus before changing it.",
                );
            }
            $next = $on === null ? $current->void() : $current->withEnd($on);
            if (!$next->voided) {
                $this->noOverlap($next);
            }
            $this->authorize($actor);
            $journal = $this->ledger->record(
                $current,
                $next,
                $operation,
                $actor,
                $action,
                $request,
            );
            $this->repository->save($next, $current->version);
            $this->repository->markHistory($next->id, $journal["position"]);
            $this->record(
                $operation,
                $next,
                $actor,
                $action,
                $request,
                $current->dates->end?->format("Y-m-d"),
                on: $journal["confirmed_at"],
            );
            $this->authorize($actor);
        });
    }

    /** @return array<string, mixed> */
    public function history(
        EntityId $student,
        EntityId $id,
        ?EntityId $after = null,
    ): array {
        $actor = $this->access->requirePermission("sis:registration:manage");
        return $this->transactions->run(function () use ($student, $id, $after, $actor): array {
            $this->repository->lockStudent($student);
            $this->repository->lock($id);
            $person = $this->admissions->student($student)->personId;
            $hiatus = $this->forStudent($student, $id);
            $status = $this->ledger->verify($hiatus);
            $rows = $this->repository->history($id, $after, 51);
            $this->audit->record($actor, "student.hiatus_history_read", $id);
            $current = $this->checkRead($student, $id, $person, $actor, $hiatus, $status);
            if ($this->repository->history($id, $after, 51) !== $rows) {
                throw new ConcurrentModificationException("The saved hiatus history changed.");
            }
            return $this->historyPage($current, $after, $rows);
        });
    }

    private function historyPage(StudentHiatus $current, ?EntityId $after, array $rows): array
    {
        $more = count($rows) > 50;
        $verified = $this->ledger->evidencePage($current, $rows);
        $rows = array_slice($rows, 0, 50);
        $items = [];
        foreach ($rows as $row) {
            $data = $this->payload($row);
            $items[] = [
                "id" => $row["id"],
                "history_tracked" => $verified[$row["id"]],
                "action" => $row["action"],
                "actor_id" => $row["actor_id"],
                "actor_name" => \Domain\Shared\ValueObject\ActorName::short(
                    (string) $row["actor_given_name"],
                    (string) $row["actor_family_name"],
                ) ?? "",
                "created_at" => $row["created_at"],
                "note" => $data["request"]["note"],
                "previous_ends_on" => $data["previous_ends_on"],
                "new_ends_on" => $data["new_ends_on"],
                "return_result" => $data["return_result"] ?? null,
            ];
        }
        return [
            "student_id" => $current->studentId->value,
            "hiatus_id" => $current->id->value,
            "after" => $after?->value,
            "items" => $items,
            "next_after" => $more ? (string) $rows[49]["id"] : null,
        ];
    }

    private function checkRead(
        EntityId $student,
        EntityId $id,
        EntityId $person,
        EntityId $actor,
        StudentHiatus $before,
        array $status,
    ): StudentHiatus {
        $this->authorize($actor);
        $current = $this->forStudent($student, $id);
        if (
            $this->admissions->student($student)->personId->value !== $person->value ||
            $current->revision() !== $before->revision() || $this->ledger->verify($current) !== $status
        ) {
            throw new ConcurrentModificationException("The saved hiatus changed.");
        }
        return $current;
    }

    private function forStudent(EntityId $student, EntityId $id): StudentHiatus
    {
        $hiatus = $this->repository->find($id);
        if ($hiatus === null || $hiatus->studentId->value !== $student->value) {
            throw new RecordNotFoundException("Hiatus record not found.");
        }
        return $hiatus;
    }

    private function noOverlap(StudentHiatus $hiatus): void
    {
        if ($this->repository->overlaps($hiatus)) {
            throw new ValidationException([
                [
                    "field" => "ends_on",
                    "message" =>
                        "Dates overlap another non-voided record of this hiatus type.",
                ],
            ]);
        }
    }

    /** @param array<string, mixed> $request */
    private function repeated(
        EntityId $operation,
        EntityId $id,
        EntityId $actor,
        string $action,
        #[\SensitiveParameter] array $request,
    ): bool {
        $record = $this->repository->action($operation);
        if ($record === null) {
            return false;
        }
        if (
            $record["hiatus_id"] !== $id->value ||
            $record["actor_id"] !== $actor->value ||
            $record["action"] !== $action ||
            !HiatusLedger::same($this->payload($record)["request"], $request)
        ) {
            throw new ConcurrentModificationException(
                "The operation belongs to a different hiatus change.",
            );
        }
        $current =
        $this->repository->find($id) ??
        throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
        $this->ledger->retry($current, $operation, $actor, $action, $request);
        $this->authorize($actor);
        return true;
    }

    /**
     * @param array<string, mixed> $request
     * @param array<string, mixed>|null $impactResult
     */
    private function record(
        EntityId $operation,
        StudentHiatus $hiatus,
        EntityId $actor,
        string $action,
        #[\SensitiveParameter] array $request,
        ?string $previousEnd,
        ?array $impactResult = null,
        ?string $on = null,
    ): void {
        $this->repository->addAction(
            $operation,
            $hiatus->id,
            $actor,
            $action,
            $this->cipher->seal(
                json_encode(
                    [
                        "impact_result" => $impactResult,
                        "request" => $request,
                        "previous_ends_on" => $previousEnd,
                        "new_ends_on" => $hiatus->dates->end?->format("Y-m-d"),
                    ],
                    JSON_THROW_ON_ERROR,
                ),
            ),
            $on ??
                $this->clock
                    ->now()
                    ->setTimezone(new DateTimeZone("UTC"))
                    ->format(DATE_ATOM),
        );
        $this->audit->record($actor, "student.hiatus_" . $action, $hiatus->id);
    }

    /** @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function payload(#[\SensitiveParameter] array $row): array
    {
        return json_decode(
            $this->cipher->open($row["encrypted_content"]),
            true,
            16,
            JSON_THROW_ON_ERROR,
        );
    }

    /** @return array<string, mixed> */
    private function describe(StudentHiatus $hiatus): array
    {
        return [
            "id" => $hiatus->id->value,
            "student_id" => $hiatus->studentId->value,
            "code" => $hiatus->code->value,
            "label" => $hiatus->code->label(),
            "starts_on" => $hiatus->dates->start->format("Y-m-d"),
            "ends_on" => $hiatus->dates->end?->format("Y-m-d"),
            "state" => $hiatus->state($this->clock->now()),
            "voided" => $hiatus->voided,
            "revision" => $hiatus->revision(),
        ];
    }

    private function authorize(EntityId $actor): void
    {
        if (
            $this->access->requirePermission("sis:registration:manage")
                ->value !== $actor->value
        ) {
            throw new \Domain\Shared\Exception\AccessDeniedException(
                "The case actor changed.",
            );
        }
    }

    private function note(#[\SensitiveParameter] string $value): string
    {
        $value = trim($value);
        if (
            !mb_check_encoding($value, "UTF-8") ||
            $value === "" ||
            mb_strlen($value) > 10000 ||
            preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)
        ) {
            throw new ValidationException([
                [
                    "field" => "note",
                    "message" =>
                        "Enter a staff comment of up to 10,000 characters.",
                ],
            ]);
        }
        return $value;
    }
}
