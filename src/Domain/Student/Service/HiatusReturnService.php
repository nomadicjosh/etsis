<?php

declare(strict_types=1);

namespace Domain\Student\Service;

use DateTimeImmutable;
use DateTimeZone;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Service\MessageCipher;
use Domain\Registration\Repository\RegistrationRepository;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\HiatusRepository;
use Domain\Student\Repository\StudentRecordRepository;
use Domain\Student\StudentHiatus;
use Domain\Student\ValueObject\HiatusReturnPlan;

final readonly class HiatusReturnService
{
    public function __construct(
        private HiatusRepository $history,
        private AdmissionsRepository $admissions,
        private StudentRecordRepository $students,
        private RegistrationRepository $registration,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private MessageCipher $cipher,
        private Clock $clock,
        private StudentActivityLedger $activity,
        private HiatusLedger $ledger,
        private ReviewProof $reviews,
    ) {
    }

    /** @return array<string, mixed> */
    public function review(
        EntityId $student,
        EntityId $hiatus,
        DateTimeImmutable $on,
    ): array {
        $actor = $this->access->requirePermission("sis:registration:manage");
        $person = $this->admissions->student($student)->personId;
        return $this->transactions->run(function () use (
            $student,
            $hiatus,
            $on,
            $person,
            $actor,
        ): array {
            $current = $this->lock($student, $hiatus, $person);
            $context = $this->context($current, $on);
            $this->authorize($actor);
            $revision = $this->revision($context);
            $operation = EntityId::generate();
            return $context + [
                "revision" => $revision,
                "operation_id" => $operation->value,
                "review_token" => $this->reviews->issue(
                    "hiatus.review",
                    "return",
                    $hiatus,
                    $actor,
                    $operation,
                    $revision,
                ),
            ];
        });
    }

    /** @return array<string, mixed> */
    public function commit(
        EntityId $student,
        EntityId $hiatus,
        #[\SensitiveParameter] HiatusReturnPlan $plan,
        #[\SensitiveParameter] string $reason,
    ): array {
        $actor = $this->access->requirePermission("sis:registration:manage");
        $note = trim($reason);
        if (
            !mb_check_encoding($note, "UTF-8") ||
            $note === "" ||
            mb_strlen($note) > 10000 ||
            preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $note)
        ) {
            throw new ValidationException([
                [
                    "field" => "note",
                    "message" => "Enter a reason of up to 10,000 characters.",
                ],
            ]);
        }
        $request = [
            "on" => $plan->on->format("Y-m-d"),
            "revision" => $plan->revision,
            "reactivate" => $plan->reactivate,
            "note" => $note,
        ];
        $person = $this->admissions->student($student)->personId;
        return $this->transactions->run(function () use (
            $student,
            $hiatus,
            $plan,
            $actor,
            $request,
            $person,
        ): array {
            $current = $this->lock($student, $hiatus, $person);
            $previous = $this->history->action($plan->operation);
            $this->reviews->validate(
                $plan->reviewToken,
                "hiatus.review",
                "return",
                $hiatus,
                $actor,
                $plan->operation,
                $plan->revision,
                accepted: $previous !== null,
            );
            $this->authorize($actor);
            if ($previous !== null) {
                if (
                    $previous["hiatus_id"] !== $hiatus->value ||
                    $previous["action"] !== "returned" ||
                    $previous["actor_id"] !== $actor->value ||
                    !HiatusLedger::same(
                        $this->payload($previous)["request"],
                        $request,
                    )
                ) {
                    throw new ConcurrentModificationException(
                        "The operation belongs to another return request.",
                    );
                }
                $this->ledger->retry(
                    $current,
                    $plan->operation,
                    $actor,
                    "returned",
                    $request,
                );
                $this->authorize($actor);
                return $this->verifiedReturn($student, $hiatus, $person, $plan->operation, $previous);
            }
            $context = $this->context($current, $plan->on);
            $this->reviews->validate(
                $plan->reviewToken,
                "hiatus.review",
                "return",
                $hiatus,
                $actor,
                $plan->operation,
                $plan->revision,
            );
            if (!hash_equals($this->revision($context), $plan->revision)) {
                throw new ConcurrentModificationException(
                    "The return context changed. Review it again.",
                );
            }
            $next = $current->withEnd(
                new DateTimeImmutable($context["hiatus_ends_on"]),
            );
            $result = [
                "return_on" => $context["return_on"],
                "hiatus_ends_on" => $context["hiatus_ends_on"],
                "student_active" =>
                    $plan->reactivate || $context["student"]["active"],
                "activity_changed" =>
                    $plan->reactivate && !$context["student"]["active"],
                "staff_registration_blocked" =>
                    $context["staff_registration_blocked"],
                "self_registration_blocked" =>
                    $context["self_registration_blocked"],
                "enrollments_restored" => false,
                "financial_changes" => false,
            ];
            $this->authorize($actor);
            $journal = $this->ledger->record(
                $current,
                $next,
                $plan->operation,
                $actor,
                "returned",
                $request,
                $result,
            );
            $this->history->save($next, $current->version);
            $this->history->markHistory($next->id, $journal["position"]);
            $activityOperation = null;
            $activityResult = null;
            if ($result["activity_changed"]) {
                $activityOperation = \Domain\Gradebook\ValueObject\PublishedGradeId::forVersion(
                    $plan->operation,
                    "activity.hiatus_return",
                );
                $activityResult = $this->activity->decide(
                    $this->admissions->student($student),
                    true,
                    $request["on"],
                    "hiatus_return",
                    $hiatus,
                    $activityOperation,
                    $actor,
                    $request["note"],
                    true,
                );
                $this->audit->record(
                    $actor,
                    "student.activity_updated",
                    $student,
                );
            }
            $encrypted = $this->cipher->seal(
                json_encode(
                    [
                        "request" => $request,
                        "previous_ends_on" => $current->dates->end?->format(
                            "Y-m-d",
                        ),
                        "new_ends_on" => $context["hiatus_ends_on"],
                        "return_result" => $result,
                    ],
                    JSON_THROW_ON_ERROR,
                ),
            );
            $this->history->addAction(
                $plan->operation,
                $hiatus,
                $actor,
                "returned",
                $encrypted,
                $journal["confirmed_at"],
            );
            $this->audit->record($actor, "student.hiatus_returned", $hiatus);
            $this->reviews->validate(
                $plan->reviewToken,
                "hiatus.review",
                "return",
                $hiatus,
                $actor,
                $plan->operation,
                $plan->revision,
            );
            $this->authorize($actor);
            $expected = [
                "operation_id" => $plan->operation->value,
                "hiatus_id" => $hiatus->value,
                "result" => $result,
            ];
            $saved = $this->verifiedReturn($student, $hiatus, $person, $plan->operation);
            if ($saved !== $expected) {
                throw new ConcurrentModificationException("The recorded return changed.");
            }
            $currentStudent = $this->admissions->student($student);
            if ($currentStudent->active !== $result["student_active"]) {
                throw new ConcurrentModificationException("The student activity changed. Review again.");
            }
            if ($activityOperation !== null) {
                $this->activity->verifyReceiptOperation($activityOperation);
                if ($this->activity->verify($currentStudent) !== $activityResult["version"]) {
                    throw new ConcurrentModificationException("The student activity changed. Review again.");
                }
            }
            return $saved;
        });
    }

    /**
     * The return a commit recorded under the operation, as the commit answered it. Takes the read's
     * permission and locks and records nothing.
     *
     * @return array<string, mixed>
     */
    public function committed(
        EntityId $student,
        EntityId $hiatus,
        EntityId $operation,
    ): array {
        $actor = $this->access->requirePermission("sis:registration:manage");
        return $this->transactions->run(function () use ($student, $hiatus, $operation, $actor): array {
            $person = $this->admissions->student($student)->personId;
            $this->lock($student, $hiatus, $person);
            $this->authorize($actor);
            return $this->verifiedReturn($student, $hiatus, $person, $operation);
        });
    }

    /** @return array<string, mixed> */
    public function saved(
        EntityId $student,
        EntityId $hiatus,
        EntityId $operation,
    ): array {
        $actor = $this->access->requirePermission("sis:registration:manage");
        return $this->transactions->run(function () use ($student, $hiatus, $operation, $actor): array {
            $person = $this->admissions->student($student)->personId;
            $current = $this->lock($student, $hiatus, $person);
            $row = $this->returnEvidence($hiatus, $operation);
            $this->ledger->evidencePage($current, [$row]);
            $this->audit->record($actor, "student.hiatus_return_read", $hiatus);
            $this->authorize($actor);
            return $this->verifiedReturn($student, $hiatus, $person, $operation, $row);
        });
    }

    private function verifiedReturn(
        EntityId $student,
        EntityId $hiatus,
        EntityId $person,
        EntityId $operation,
        ?array $expected = null,
    ): array {
        $current = $this->lock($student, $hiatus, $person);
        $row = $this->returnEvidence($hiatus, $operation);
        if ($expected !== null && $row !== $expected) {
            throw new ConcurrentModificationException("The recorded return evidence changed.");
        }
        if ($this->ledger->evidencePage($current, [$row])[$operation->value]) {
            $this->ledger->verifyReceiptOperation($operation);
        }
        return $this->receipt($row);
    }

    private function returnEvidence(EntityId $hiatus, EntityId $operation): array
    {
        $row = $this->history->action($operation);
        if ($row === null || $row["hiatus_id"] !== $hiatus->value || $row["action"] !== "returned") {
            throw new RecordNotFoundException("Return case not found.");
        }
        return $row;
    }

    private function lock(
        EntityId $student,
        EntityId $hiatus,
        EntityId $person,
    ): StudentHiatus {
        $this->registration->lockStudent($student);
        $this->registration->lockPerson($person);
        $this->history->lock($hiatus);
        $this->access->requirePermission("sis:registration:manage");
        if (
            $this->admissions->student($student)->personId->value !==
            $person->value
        ) {
            throw new ConcurrentModificationException(
                "The student identity changed. Review again.",
            );
        }
        $current = $this->owned($student, $hiatus);
        $this->ledger->verify($current);
        return $current;
    }

    private function owned(EntityId $student, EntityId $hiatus): StudentHiatus
    {
        $current = $this->history->find($hiatus);
        if (
            $current === null ||
            $current->studentId->value !== $student->value
        ) {
            throw new RecordNotFoundException("Hiatus record not found.");
        }
        return $current;
    }

    /** @return array<string, mixed> */
    private function context(
        StudentHiatus $hiatus,
        DateTimeImmutable $on,
    ): array {
        $date = $on->format("Y-m-d");
        $today = $this->clock->now()->format("Y-m-d");
        if ($hiatus->voided || $this->history->returned($hiatus->id) !== null) {
            throw new ValidationException([
                [
                    "field" => "hiatus",
                    "message" =>
                        "Use a non-voided hiatus without a return case.",
                ],
            ]);
        }
        if ($date <= $hiatus->dates->start->format("Y-m-d") || $date > $today) {
            throw new ValidationException([
                [
                    "field" => "return_on",
                    "message" =>
                        "Choose a return date after the hiatus start and no later than today.",
                ],
            ]);
        }
        $end = $on->modify("-1 day")->format("Y-m-d");
        $existingEnd = $hiatus->dates->end?->format("Y-m-d");
        if ($existingEnd !== null && $existingEnd < $end) {
            $end = $existingEnd;
        }
        $student = $this->admissions->student($hiatus->studentId);
        $activityVersion = $this->activity->verify($student);
        $person = $this->admissions->person($student->personId);
        // Return review discloses hold effects, not private restriction codes or notes.
        $staff = $this->registration->blockingRestriction(
            $person->id,
            $this->clock->now(),
            true,
        );
        $self = $this->registration->blockingRestriction(
            $person->id,
            $this->clock->now(),
            false,
        );
        return [
            "activity_version" => $activityVersion,
            "student" => [
                "id" => $student->id->value,
                "given_name" => $person->givenName,
                "family_name" => $person->familyName,
                "institutional_id" => $person->institutionalId->value,
                "active" => $student->active,
            ],
            "primary_program" => $this->students->program($student->programId),
            "entry_term" => $this->students->term($student->entryTermId),
            "hiatus_id" => $hiatus->id->value,
            "hiatus_revision" => $hiatus->revision(),
            "hiatus_label" => $hiatus->code->label(),
            "hiatus_starts_on" => $hiatus->dates->start->format("Y-m-d"),
            "hiatus_ends_on" => $end,
            "return_on" => $date,
            "today" => $today,
            "timezone" => $this->clock->now()->getTimezone()->getName(),
            "staff_registration_blocked" => $staff !== null,
            "self_registration_blocked" => $self !== null,
            "hold_revision" => hash(
                "sha256",
                json_encode(
                    [$staff?->id->value, $self?->id->value],
                    JSON_THROW_ON_ERROR,
                ),
            ),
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

    /** @param array<string, mixed> $context */
    private function revision(array $context): string
    {
        return hash("sha256", json_encode($context, JSON_THROW_ON_ERROR));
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

    /** @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function receipt(#[\SensitiveParameter] array $row): array
    {
        return [
            "operation_id" => $row["id"],
            "hiatus_id" => $row["hiatus_id"],
            "result" => $this->payload($row)["return_result"],
        ];
    }
}
