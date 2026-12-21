<?php

declare(strict_types=1);

namespace Domain\Student\Service;

use DateTimeImmutable;
use DateTimeZone;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Registration\Repository\RegistrationRepository;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Registration\Service\RegistrationBilling;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Enum\HiatusCode;
use Domain\Student\Repository\HiatusImpactRepository;
use Domain\Student\Repository\HiatusRepository;
use Domain\Student\StudentHiatus;
use Domain\Student\ValueObject\HiatusImpact;
use Domain\Student\ValueObject\HiatusPolicy;

final readonly class HiatusWorkflowService
{
    public function __construct(
        private HiatusService $hiatuses,
        private HiatusRepository $history,
        private HiatusImpactRepository $impacts,
        private RegistrationRepository $registration,
        private AdmissionsRepository $admissions,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private HiatusPolicy $policy,
        private \Domain\Registration\Service\CourseDropService $drops,
        private \Domain\Registration\Service\DropPolicyService $dropPolicies,
        private StudentActivityLedger $activity,
        private ReviewProof $reviews,
        private RegistrationBilling $billing,
    ) {
    }

    /** @return array<string, mixed> */
    public function review(
        EntityId $student,
        HiatusCode $code,
        DateRange $dates,
    ): array {
        $actor = $this->access->requirePermission("sis:registration:manage");
        $routing = $this->routing($student, $dates);
        return $this->transactions->run(function () use (
            $student,
            $code,
            $dates,
            $routing,
            $actor,
        ): array {
            $this->lock($student, $routing);
            $context = $this->context($student, $code, $dates, $routing, new HistoryReadBudget());
            $proposal = $this->policy->for($code);
            $now = $context["effective_now"];
            $this->authorize($actor);
            $operation = EntityId::generate();
            $revision = $this->revision($context);
            return $context + [
                "revision" => $revision,
                "operation_id" => $operation->value,
                "review_token" => $this->reviews->issue(
                    "hiatus.review",
                    "start",
                    $student,
                    $actor,
                    $operation,
                    $revision,
                ),
                "defaults" => [
                    "deactivate" =>
                        $proposal["deactivate"] &&
                        $now &&
                        $context["student"]["active"],
                    "section_ids" =>
                        $proposal["courses"] && $now
                            ? array_column(
                                array_filter(
                                    $context["courses"],
                                    static fn(array $row): bool => $row[
                                        "eligible"
                                    ],
                                ),
                                "section_id",
                            )
                            : [],
                ],
            ];
        });
    }

    /** @return array<string, mixed> */
    public function commit(
        StudentHiatus $hiatus,
        #[\SensitiveParameter] string $note,
        HiatusImpact $impact,
        #[\SensitiveParameter] string $reviewToken,
    ): array {
        $actor = $this->access->requirePermission("sis:registration:manage");
        $this->reviews->validate(
            $reviewToken,
            "hiatus.review",
            "start",
            $hiatus->studentId,
            $actor,
            $hiatus->id,
            $impact->revision,
            accepted: $this->history->find($hiatus->id) !== null,
        );
        if ($this->history->find($hiatus->id) !== null) {
            return $this->replay($hiatus, $note, $impact);
        }
        $routing = $this->routing($hiatus->studentId, $hiatus->dates);
        return $this->transactions->run(function () use (
            $hiatus,
            $note,
            $impact,
            $routing,
            $actor,
            $reviewToken,
        ): array {
            $this->lock($hiatus->studentId, $routing);
            if ($this->history->find($hiatus->id) !== null) {
                return $this->replay($hiatus, $note, $impact);
            }
            $this->reviews->validate(
                $reviewToken,
                "hiatus.review",
                "start",
                $hiatus->studentId,
                $actor,
                $hiatus->id,
                $impact->revision,
            );
            $this->authorize($actor);
            $budget = new HistoryReadBudget();
            $context = $this->context(
                $hiatus->studentId,
                $hiatus->code,
                $hiatus->dates,
                $routing,
                $budget,
            );
            if (!hash_equals($this->revision($context), $impact->revision)) {
                throw new ConcurrentModificationException(
                    "Review the current hiatus plan before confirming.",
                );
            }
            if (
                !$context["effective_now"] &&
                ($impact->deactivate || $impact->sections !== [])
            ) {
                throw new ValidationException([
                    [
                        "field" => "starts_on",
                        "message" =>
                            "Course and activity changes need an effective date today or earlier.",
                    ],
                ]);
            }
            $courses = array_column($context["courses"], null, "section_id");
            $changes = [];
            $creditQuotes = [];
            foreach ($impact->sections as $section) {
                $row = $courses[$section->value] ?? null;
                if ($row === null || !$row["eligible"]) {
                    throw new ValidationException([
                        [
                            "field" => "sections",
                            "message" =>
                                "Only reviewed, ungraded enrollments valid on the effective date can be changed.",
                        ],
                    ]);
                }
                if (isset($row['withdrawal_credit'])) {
                    $quote = $this->billing->withdrawalCreditQuote(
                        $hiatus->studentId,
                        new EntityId($row['term_id']),
                        new EntityId($row['id']),
                        $row['drop_policy']['credit_basis_points'],
                        $budget,
                    );
                    if (!hash_equals($row['withdrawal_credit_revision'], $quote->fingerprint())) {
                        throw new ConcurrentModificationException(\Codefy\Framework\Helpers\trans(
                            'The registration charges changed. Review again.',
                        ));
                    }
                    $creditQuotes[] = $quote->after();
                }
                $changes[] = [
                    "enrollment_id" => $row["id"],
                    "section_id" => $section->value,
                    "course_code" => $row["course_code"],
                    "term_code" => $row["term_code"],
                    "previous_status" => $row["status"],
                    "status" => $row["proposed_status"],
                    "effective_date" => $context["starts_on"],
                    "basis" => $row["basis"],
                    "grade_code" => $row["basis"] === 'audit' ? null : $row["drop_policy"]["grade_code"],
                    "academic_records_removed" =>
                        $row["drop_policy"]["delete_records"],
                    "course_charge" => $row["drop_policy"]["delete_records"]
                        ? "reverse_if_present"
                        : "kept",
                ];
            }
            $result = [
                "course_changes" => $changes,
                "student_activity_changed" =>
                    $impact->deactivate && $context["student"]["active"],
                "student_active" => $impact->deactivate
                    ? false
                    : $context["student"]["active"],
                "automatic_refund" => false,
            ];
            $sectionIds = array_map(static fn(EntityId $id): string => $id->value, $impact->sections);
            $dependencyRead = $sectionIds === [] ? null : $this->drops->dependencies(
                $hiatus->studentId,
                $sectionIds,
                $budget,
            );
            if ($dependencyRead?->blocked()) {
                throw new ValidationException([['field' => 'sections',
                    'message' => 'Include the linked courses in this plan to avoid an unsupported co-requisite.']]);
            }
            $dropResults = [];
            foreach ($impact->sections as $index => $section) {
                $row = $courses[$section->value];
                $enrollment = $this->registration->enrollment(
                    $hiatus->studentId,
                    $section,
                );
                if (
                    $enrollment === null ||
                    $enrollment->id->value !== $row["id"] ||
                    $enrollment->basis->value !== $row["basis"] ||
                    $enrollment->version !== $row["version"]
                ) {
                    throw new ConcurrentModificationException(
                        "The enrollment changed before confirmation.",
                    );
                }
                $dropped = $this->drops->dropEffective(
                    $hiatus->studentId,
                    $section,
                    $context["starts_on"],
                    $sectionIds,
                    $dependencyRead,
                    $budget,
                );
                if (
                    ($this->billing->tuitionWithdrawalQuote(
                        $hiatus->studentId,
                        new EntityId($row['term_id']),
                        new EntityId($row['id']),
                        $context['starts_on'],
                        $row['drop_policy']['delete_records']
                    )['revision'] ?? null)
                    !== ($row['tuition_refund']['revision'] ?? null)
                ) {
                    throw new ConcurrentModificationException();
                }
                if (
                    $dropped['enrollment_id'] !== $row['id'] ||
                    ($dropped['basis'] ?? 'standard') !== $row['basis'] ||
                    $dropped['academic_records_removed'] !== $row['drop_policy']['delete_records']
                ) {
                    throw new ConcurrentModificationException('The confirmed course differs from the hiatus plan.');
                }
                if (($dropped['withdrawal_credit'] ?? null) !== ($row['withdrawal_credit'] ?? null)) {
                    throw new ConcurrentModificationException(\Codefy\Framework\Helpers\trans(
                        'The registration charges changed. Review again.',
                    ));
                }
                $result["course_changes"][$index]["course_charge"] =
                    $dropped["course_charge"];
                $result["course_changes"][$index]["drop_operation_id"] =
                    $dropped["operation_id"];
                $dropResults[$dropped["operation_id"]] = $dropped;
                $this->audit->record(
                    $actor,
                    "registration.effective_dropped",
                    $enrollment->id,
                );
            }
            $recorded = new HiatusImpact(
                $impact->deactivate,
                $impact->revision,
                $result,
                ...$impact->sections,
            );
            $this->reviews->validate(
                $reviewToken,
                "hiatus.review",
                "start",
                $hiatus->studentId,
                $actor,
                $hiatus->id,
                $impact->revision,
            );
            $this->hiatuses->create($hiatus, $note, $recorded);
            $activityOperation = null;
            $activityResult = null;
            if ($result["student_activity_changed"]) {
                $activityOperation = \Domain\Gradebook\ValueObject\PublishedGradeId::forVersion(
                    $hiatus->id,
                    "activity.hiatus",
                );
                $activityResult = $this->activity->decide(
                    $this->admissions->student($hiatus->studentId),
                    false,
                    $context["starts_on"],
                    "hiatus",
                    $hiatus->id,
                    $activityOperation,
                    $actor,
                    $note,
                    true,
                );
                $this->audit->record(
                    $actor,
                    "student.activity_updated",
                    $hiatus->studentId,
                );
            }
            $this->reviews->validate(
                $reviewToken,
                "hiatus.review",
                "start",
                $hiatus->studentId,
                $actor,
                $hiatus->id,
                $impact->revision,
            );
            if (
                $dependencyRead !== null && $this->drops->dependencies(
                    $hiatus->studentId,
                    $sectionIds,
                    $budget,
                )->revision() !== $dependencyRead->revision()
            ) {
                throw new ConcurrentModificationException('Co-requisite support changed. Review this plan again.');
            }
            if ($context['corequisite_policy'] !== $this->drops->dependencyPolicy()) {
                throw new ConcurrentModificationException('Registration policy changed. Review this plan again.');
            }
            foreach ($creditQuotes as $quote) {
                $this->billing->verifyWithdrawalCredit($quote, $budget);
            }
            foreach ($impact->sections as $section) {
                $row = $courses[$section->value];
                if (
                    ($this->billing->tuitionWithdrawalQuote(
                        $hiatus->studentId,
                        new EntityId($row['term_id']),
                        new EntityId($row['id']),
                        $context['starts_on'],
                        $row['drop_policy']['delete_records']
                    )['revision'] ?? null)
                    !== ($row['tuition_refund']['revision'] ?? null)
                ) {
                    throw new ConcurrentModificationException();
                }
                if (
                    array_key_exists('credit_basis_points', $row['drop_policy']) &&
                    $this->dropPolicies->outcome(
                        new EntityId($row['term_id']),
                        $context['starts_on'],
                        $hiatus->studentId,
                        new EntityId($row['id']),
                        $section,
                        $budget
                    ) !== $row['drop_policy']
                ) {
                    throw new ConcurrentModificationException(\Codefy\Framework\Helpers\trans(
                        'The withdrawal policy changed before completion.',
                    ));
                }
            }
            $this->authorize($actor);
            $saved = $this->hiatuses->view($hiatus->studentId, $hiatus->id);
            $current = $this->admissions->student($hiatus->studentId);
            if (
                !HiatusLedger::same($saved["impact"], $result) ||
                $current->personId->value !== $routing["person"]->value ||
                $current->active !== $result["student_active"]
            ) {
                throw new ConcurrentModificationException("The recorded hiatus outcome changed. Review again.");
            }
            foreach ($dropResults as $operation => $drop) {
                if (!HiatusLedger::same($this->drops->receipt(new EntityId($operation), $hiatus->studentId), $drop)) {
                    throw new ConcurrentModificationException("A recorded course change differs from the hiatus plan.");
                }
            }
            if ($activityOperation !== null) {
                $this->activity->verifyReceiptOperation($activityOperation);
                if ($this->activity->verify($current) !== $activityResult["version"]) {
                    throw new ConcurrentModificationException("The student activity changed. Review again.");
                }
            }
            $this->reviews->validate(
                $reviewToken,
                "hiatus.review",
                "start",
                $hiatus->studentId,
                $actor,
                $hiatus->id,
                $impact->revision,
            );
            return ["id" => $hiatus->id->value, "impact" => $result];
        });
    }

    /**
     * The hiatus a commit started, as the commit answered it. Records nothing.
     *
     * @return array<string, mixed>
     */
    public function started(
        StudentHiatus $hiatus,
        #[\SensitiveParameter] string $note,
        HiatusImpact $impact,
    ): array {
        $this->access->requirePermission("sis:registration:manage");
        if ($this->history->find($hiatus->id) === null) {
            throw new RecordNotFoundException("Hiatus record not found.");
        }
        return ["id" => $hiatus->id->value, "impact" => $this->hiatuses->recordedImpact($hiatus, $note, $impact)];
    }

    /** @return array<string, mixed> */
    private function replay(
        StudentHiatus $hiatus,
        #[\SensitiveParameter] string $note,
        HiatusImpact $impact,
    ): array {
        $this->hiatuses->create($hiatus, $note, $impact);
        return [
            "id" => $hiatus->id->value,
            "impact" => $this->hiatuses->view($hiatus->studentId, $hiatus->id)[
                "impact"
            ],
        ];
    }

    /** @return array{person: EntityId, rows: list<array<string, mixed>>} */
    private function routing(EntityId $student, DateRange $dates): array
    {
        $rows = $this->impacts->enrollments(
            $student,
            $dates->start->format("Y-m-d"),
        );
        $this->bounded($rows);
        return [
            "person" => $this->admissions->student($student)->personId,
            "rows" => $rows,
        ];
    }

    /** @param array{person: EntityId, rows: list<array<string, mixed>>} $routing */
    private function lock(EntityId $student, array $routing): void
    {
        $this->registration->lockStudent($student);
        $this->registration->lockPerson($routing["person"]);
        if (
            $this->admissions->student($student)->personId->value !==
            $routing["person"]->value
        ) {
            throw new ConcurrentModificationException(
                "The student identity changed. Review again.",
            );
        }
        $this->access->requirePermission("sis:registration:manage");
        foreach (["section_id", "course_id", "term_id"] as $field) {
            $ids = array_unique(array_column($routing["rows"], $field));
            sort($ids, SORT_STRING);
            foreach ($ids as $id) {
                $entity = new EntityId($id);
                if ($field === "section_id") {
                    $this->registration->lockSection($entity);
                } elseif ($field === "course_id") {
                    $this->registration->lockCourse($entity);
                } else {
                    $this->impacts->lockTerm($entity);
                }
            }
        }
    }

    /** @param array{person: EntityId, rows: list<array<string, mixed>>} $routing
     * @return array<string, mixed>
     */
    private function context(
        EntityId $studentId,
        HiatusCode $code,
        DateRange $dates,
        array $routing,
        HistoryReadBudget $budget,
    ): array {
        $student = $this->admissions->student($studentId);
        $activityVersion = $this->activity->verify($student);
        $person = $this->admissions->person($student->personId);
        $rows = $this->impacts->enrollments(
            $studentId,
            $dates->start->format("Y-m-d"),
        );
        $this->bounded($rows);
        if (
            array_column($rows, "id") !== array_column($routing["rows"], "id")
        ) {
            throw new ConcurrentModificationException(
                "The enrollment selection changed. Review again.",
            );
        }
        $effective = $dates->start->format("Y-m-d");
        $now = $this->clock->now();
        foreach ($rows as &$row) {
            $registered = new DateTimeImmutable(
                $row["registered_at"],
                new DateTimeZone("UTC"),
            )
                ->setTimezone($now->getTimezone())
                ->format("Y-m-d");
            $posted =
            $row["grade_id"] !== null ||
            $row["completed_milli"] !== 0 ||
            $row["grade_points_milli"] !== 0;
            $row["eligible"] =
            !$posted &&
            $registered <= $effective &&
            $effective <= $now->format("Y-m-d");
            $row["reason"] = $posted
            ? "Final grade posted — keep; use the grade-change review process."
            : ($registered > $effective
                    ? "Registered after this effective date — review separately."
                    : ($effective > $now->format("Y-m-d")
                        ? "Scheduled date — record history without immediate changes."
                        : ""));
            unset(
                $row["grade_id"],
                $row["completed_milli"],
                $row["grade_points_milli"],
            );
            $row["drop_policy"] = $this->dropPolicies->outcome(
                new EntityId($row["term_id"]),
                $effective,
                $studentId,
                new EntityId($row["id"]),
                new EntityId($row["section_id"]),
                $budget,
            );
            $tuitionRefund = $row['eligible'] ? $this->billing->tuitionWithdrawalQuote(
                $studentId,
                new EntityId($row['term_id']),
                new EntityId($row['id']),
                $effective,
                $row['drop_policy']['delete_records']
            ) : null;
            if ($tuitionRefund !== null) {
                $row['tuition_refund'] = $tuitionRefund;
            }
            if ($tuitionRefund === null && $row['eligible'] && ($row['drop_policy']['credit_basis_points'] ?? 0) > 0) {
                $quote = $this->billing->withdrawalCreditQuote(
                    $studentId,
                    new EntityId($row['term_id']),
                    new EntityId($row['id']),
                    $row['drop_policy']['credit_basis_points'],
                    $budget,
                );
                $row['withdrawal_credit'] = $quote->summary();
                $row['withdrawal_credit_revision'] = $quote->fingerprint();
            }
            $row["proposed_status"] = $row["drop_policy"]["delete_records"]
            ? "D"
            : "W";
        }
        unset($row);
        return [
            "activity_version" => $activityVersion,
            "corequisite_policy" => $this->drops->dependencyPolicy(),
            "student" => [
                "id" => $studentId->value,
                "given_name" => $person->givenName,
                "family_name" => $person->familyName,
                "institutional_id" => $person->institutionalId->value,
                "active" => $student->active,
            ],
            "code" => $code->value,
            "label" => $code->label(),
            "starts_on" => $effective,
            "ends_on" => $dates->end?->format("Y-m-d"),
            "effective_now" => $effective <= $now->format("Y-m-d"),
            "courses" => $rows,
            "today" => $now->format("Y-m-d"),
            "timezone" => $now->getTimezone()->getName(),
        ];
    }

    /** @param list<array<string, mixed>> $rows */
    private function bounded(array $rows): void
    {
        if (count($rows) > 100) {
            throw new ValidationException([
                [
                    "field" => "sections",
                    "message" =>
                        "This case exceeds 100 open enrollments and requires a focused registrar review.",
                ],
            ]);
        }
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
}
