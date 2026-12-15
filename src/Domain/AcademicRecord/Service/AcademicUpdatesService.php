<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Service;

use DateTimeImmutable;
use DateTimeZone;
use Domain\AcademicRecord\Repository\AcademicCreditRepository;
use Domain\AcademicRecord\Repository\AcademicUpdatesRepository;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Person\Person;
use Domain\Person\Repository\PersonAccountRepository;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans_html;

final readonly class AcademicUpdatesService
{
    public function __construct(
        private AcademicUpdatesRepository $updates,
        private PersonAccountRepository $accounts,
        private AdmissionsRepository $people,
        private InstitutionalCreditLedger $credits,
        private AcademicCreditRepository $records,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {
    }

    private function person(EntityId $actor): Person
    {
        $person = $this->accounts->findByUser($actor);
        if (
            $person?->ownerUserId?->value !== $actor->value ||
            $this->access->authenticatedUserId()->value !== $actor->value
        ) {
            throw new AccessDeniedException();
        }
        return $person;
    }

    public function page(bool $unreadOnly = true, ?string $afterAt = null, ?EntityId $after = null): array
    {
        $actor = $this->access->authenticatedUserId();
        $person = $this->person($actor);
        if (($afterAt === null) !== ($after === null)) {
            throw new InvalidArgumentException(trans_html("Use the complete academic notification cursor."));
        }
        if ($afterAt !== null) {
            $at = DateTimeImmutable::createFromFormat("!Y-m-d\TH:i:s.u\Z", $afterAt);
            if (!$at || $at->format("Y-m-d\TH:i:s.u\Z") !== $afterAt) {
                throw new InvalidArgumentException(trans_html("Use a valid academic notification cursor."));
            }
        }
        $inventory = $this->updates->page($actor, $person->id, $unreadOnly, $afterAt, $after);
        $rows = array_slice($inventory, 0, 20);
        $items = array_map(
            static fn(array $row): array => array_intersect_key(
                $row,
                array_flip([
                    "id",
                    "status",
                    "recorded_at",
                    "course_code",
                    "course_title",
                    "section_code",
                    "term_code",
                ]),
            ) + ["revision" => (int) $row["revision"], "unread" => $row["read_at"] === null],
            $rows,
        );
        if (
            $this->person($actor)->id->value !== $person->id->value ||
            $inventory !== $this->updates->page($actor, $person->id, $unreadOnly, $afterAt, $after)
        ) {
            throw new ConcurrentModificationException(trans_html("Academic notifications changed. Refresh the list."));
        }
        $last = $rows === [] ? null : $rows[array_key_last($rows)];
        return [
            "items" => $items,
            "next" => count($inventory) > 20 ? ["at" => $last["recorded_at"], "id" => $last["id"]] : null,
        ];
    }

    public function detail(EntityId $notice): array
    {
        $actor = $this->access->authenticatedUserId();
        $person = $this->person($actor);
        $row = $this->updates->owned($actor, $person->id, $notice) ?? throw new AccessDeniedException();
        $student = new EntityId($row["student_id"]);
        $credit = new EntityId($row["credit_id"]);
        return $this->transactions->run(function () use ($actor, $person, $notice, $row, $student, $credit): array {
            $record = $this->currentRecord($actor, $person, $student, $credit, $row["enrollment_id"]);
            if ($this->updates->owned($actor, $person->id, $notice) !== $row) {
                throw new ConcurrentModificationException(
                    trans_html("Academic notifications changed. Refresh the list."),
                );
            }
            return [
                "notice_id" => $notice->value,
                "notice_revision" => (int) $row["revision"],
                "notice_status" => $row["status"],
            ] + $record;
        });
    }

    public function ownerRecord(EntityId $credit): array
    {
        $actor = $this->access->authenticatedUserId();
        $person = $this->person($actor);
        try {
            $source = $this->records->projection($credit) ?? throw new AccessDeniedException();
            $student = new EntityId($source["student_id"]);
            if (
                $source["credit_type"] !== "institutional" ||
                $this->people->student($student)->personId->value !== $person->id->value
            ) {
                throw new AccessDeniedException();
            }
            return $this->transactions->run(fn (): array => $this->currentRecord($actor, $person, $student, $credit));
        } catch (RecordNotFoundException) {
            throw new AccessDeniedException();
        }
    }

    /** The owner view never follows removed attempts into the restricted archive. */
    private function currentRecord(
        EntityId $actor,
        Person $person,
        EntityId $student,
        EntityId $credit,
        ?string $expectedEnrollment = null,
    ): array {
        $this->records->lockStudent($student);
        $this->people->lockPerson($person->id);
        $this->requireCurrentOwner($actor, $person, $student);
        $facts = $this->credits->auditFacts($credit, $student, includeCoursework: true);
        $record = $facts["credit"];
        if ($record["status"] === "D" || ($facts["continuing_education_only"] ?? false)) {
            throw new AccessDeniedException();
        }
        $term = $facts["retained_term_code"] ?? $this->records->term(new EntityId($record["term_id"]))["code"];
        $this->requireCurrentOwner($actor, $person, $student);
        if (
            ($expectedEnrollment !== null && $record["source_id"] !== $expectedEnrollment) ||
            $this->records->projection($credit) != $record
        ) {
            throw new ConcurrentModificationException(
                trans_html("The academic record changed. Open the notification again."),
            );
        }

        return [
            "credit_id" => $credit->value,
            "course_code" => $record["course_code"],
            "course_title" => $record["course_title"],
            "grade" => $facts["grade"]["code"] ?? null,
            "status" => $record["status"],
            "term_code" => $term,
            "term_label_retained" => $facts["retained_term_code"] !== null,
            "completed_milli" => (int) $record["completed_milli"],
            ...($facts['current_coursework'] === null ? [] : [
                'coursework_summary' => $facts['current_coursework'],
            ]),
        ];
    }

    private function requireCurrentOwner(EntityId $actor, Person $person, EntityId $student): void
    {
        if (
            $this->person($actor)->id->value !== $person->id->value ||
            $this->people->student($student)->personId->value !== $person->id->value
        ) {
            throw new AccessDeniedException();
        }
    }

    public function read(EntityId $notice, int $revision): array
    {
        return $this->mutate($notice, $revision, false);
    }

    public function delete(EntityId $notice, int $revision): array
    {
        return $this->mutate($notice, $revision, true);
    }

    private function mutate(EntityId $notice, int $revision, bool $delete): array
    {
        $actor = $this->access->authenticatedUserId();
        $person = $this->person($actor);
        return $this->transactions->run(function () use ($actor, $person, $notice, $revision, $delete): array {
            $this->people->lockPerson($person->id);
            $this->person($actor);
            $row = $this->updates->owned($actor, $person->id, $notice);
            if ($row === null && $delete) {
                return ["deleted" => true];
            }
            if ($row === null) {
                throw new AccessDeniedException();
            }
            $this->updates->lock($notice);
            $row = $this->updates->owned($actor, $person->id, $notice) ?? throw new AccessDeniedException();
            if ((int) $row["revision"] !== $revision) {
                throw new ConcurrentModificationException(trans_html("Reload the current academic notification."));
            }
            if ($delete) {
                $this->updates->delete($actor, $person->id, $notice);
                $this->audit->record($actor, "academic.notification_deleted", $notice);
            } elseif ($row["read_at"] === null) {
                $row["read_at"] = $this->clock
                    ->now()
                    ->setTimezone(new DateTimeZone("UTC"))
                    ->format("Y-m-d\TH:i:s.u\Z");
                $this->updates->markRead($actor, $notice, $row["read_at"]);
                $this->audit->record($actor, "academic.notification_read", $notice);
            }
            if (
                $this->person($actor)->id->value !== $person->id->value ||
                $this->updates->owned($actor, $person->id, $notice) != ($delete ? null : $row)
            ) {
                throw new ConcurrentModificationException(
                    trans_html("Academic notifications changed. Refresh the list."),
                );
            }
            return $delete ? ["deleted" => true] : ["unread" => false];
        });
    }
}
