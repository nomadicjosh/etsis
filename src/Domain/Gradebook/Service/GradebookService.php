<?php

declare(strict_types=1);

namespace Domain\Gradebook\Service;

use DateTimeImmutable;
use DomainException;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Gradebook\ValueObject\CourseworkGradePolicy;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Gradebook\Assignment;
use Domain\Gradebook\AssignmentScore;
use Domain\Gradebook\Repository\GradebookRepository;
use Domain\Gradebook\ValueObject\GradebookCalculation;
use Domain\Registration\Enrollment;
use Domain\Registration\Repository\RegistrationRepository;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

final readonly class GradebookService
{
    public function __construct(
        private GradebookRepository $repository,
        private RegistrationRepository $registration,
        private AdmissionsRepository $admissions,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private \Domain\AcademicRecord\Service\InstitutionalCreditLedger $credits,
        private GradeComparisonPolicyService $comparisonPolicies,
    ) {
    }

    /** @return array<string, mixed> */
    public function calculationSetup(EntityId $section): array
    {
        $this->access->authenticatedUserId();
        $this->faculty($section);
        return $this->calculationContext($section);
    }

    /** @param array<string, int> $weights
     * @param list<array{title:string, weight_hundredths:int, assignments:list<string>, drop_lowest?:int,
     * protected_assignments?:list<string>, cap_at_hundred?:bool, bonus_only_cap_hundredths?:int,
     * regular_bonus_cap_hundredths?:int}> $categories
     * @return array<string, mixed>
     */
    public function saveCalculation(
        EntityId $section,
        string $mode,
        array $weights,
        string $revision,
        array $categories = [],
        ?CourseworkGradePolicy $gradePolicy = null,
        ?string $gradePolicyScope = null,
    ): array {
        $this->access->authenticatedUserId();
        $this->faculty($section);
        return $this->transactions->run(function () use (
            $section,
            $mode,
            $weights,
            $categories,
            $revision,
            $gradePolicy,
            $gradePolicyScope,
        ): array {
            $this->registration->lockSection($section);
            $actor = $this->faculty($section);
            $context = $this->calculationContext($section);
            $scope = $gradePolicyScope ?? ($gradePolicy !== null && $gradePolicy->facts != $context['grade_policy']
                ? 'section' : $context['grade_policy_scope']);
            if (!in_array($scope, ['institution', 'section'], true)) {
                throw new ValidationException([[
                    'field' => 'grade_policy_scope',
                    'message' => \Codefy\Framework\Helpers\trans(
                        'Choose institutional inheritance or a section override.'
                    ),
                ]]);
            }
            $policy = $scope === 'institution'
                ? new CourseworkGradePolicy($context['institutional_grade_policy']['rules'])
                : ($gradePolicy ?? new CourseworkGradePolicy($context['grade_policy']));
            $policyChanged = $policy->facts != $context['grade_policy'] || $scope !== $context['grade_policy_scope'];
            if ($policyChanged) {
                $this->access->requirePermission("sis:gradebook:calculation-policy");
            }
            $calculation = $this->calculation(
                ["mode" => $mode, "weights" => $weights, "categories" => $categories],
                $context["assignments"],
            );
            if (!hash_equals($context["revision"], $revision)) {
                throw new ConcurrentModificationException(
                    "The assignments or calculation changed. Reload gradebook setup.",
                );
            }
            $known = array_fill_keys(array_column($context["assignments"], "id"), true);
            if (array_diff_key(array_fill_keys($calculation->assignmentIds(), true), $known) !== []) {
                throw new ValidationException([
                    [
                        "field" => $calculation->mode === "category" ? "categories" : "weights",
                        "message" => "Choose assignments from this section only.",
                    ],
                ]);
            }
            $this->repository->saveCalculation(
                $section,
                $calculation->mode,
                $calculation->weights,
                $context["version"],
                $calculation->categories,
                $scope === 'institution' ? null : $policy->facts,
            );
            $saved = $this->calculationContext($section);
            $this->audit->record($actor, "gradebook.calculation.updated", $section);
            $this->sameFaculty($section, $actor);
            if (
                $policyChanged &&
                $this->access->requirePermission("sis:gradebook:calculation-policy")->value !==
                    $actor->value
            ) {
                throw new AccessDeniedException(
                    "The gradebook policy account changed. Reload setup.",
                );
            }
            $current = $this->calculationContext($section);
            if ($saved !== $current) {
                throw new ConcurrentModificationException(
                    "Gradebook setup changed during the required audit. Reload setup.",
                );
            }
            return $current;
        });
    }

    /** @return array<string, mixed> */
    private function calculationContext(EntityId $section): array
    {
        $settings = $this->comparisonPolicies->resolve($this->repository->calculation($section), true);
        $assignments = $this->repository->assignments($section, GradebookCalculation::LIMIT + 1);
        if (count($assignments) > GradebookCalculation::LIMIT) {
            throw new ValidationException([
                [
                    "field" => "weights",
                    "message" => "This gradebook exceeds the 500-assignment calculation limit.",
                ],
            ]);
        }
        $this->calculation($settings, $assignments);
        return [
            "grade_policy" => $settings["grade_policy"],
            'grade_policy_scope' => $settings['grade_policy_scope'],
            'grade_policy_reference' => $settings['grade_policy_reference'],
            'institutional_grade_policy' => $settings['institutional_grade_policy'],
            "can_manage_grade_policy" => $this->canManageGradePolicy(),
            "mode" => $settings["mode"],
            "weights" => $settings["weights"],
            "categories" => $settings["categories"],
            "version" => $settings["revision"],
            "assignments" => $assignments,
            "revision" => hash("sha256", json_encode([$settings, $assignments], JSON_THROW_ON_ERROR)),
        ];
    }

    private function canManageGradePolicy(): bool
    {
        try {
            $this->access->requirePermission("sis:gradebook:calculation-policy");
            return true;
        } catch (AccessDeniedException) {
            return false;
        }
    }

    /** @param array<string,mixed> $settings
     * @param list<array<string,mixed>> $assignments
     */
    private function calculation(array $settings, array $assignments): GradebookCalculation
    {
        $bonus = [];
        foreach ($assignments as $assignment) {
            if ($assignment["possible_hundredths"] === 0) {
                $bonus[] = $assignment["assignment_id"] ?? $assignment["id"];
            }
        }
        return new GradebookCalculation($settings["mode"], $settings["weights"], $settings["categories"], $bonus);
    }

    /** @return array<string, mixed> */
    public function summary(EntityId $student, EntityId $section, ?EntityId $expectedEnrollment = null): array
    {
        return $this->scoreOverview($student, $section, $expectedEnrollment)["summary"];
    }

    public function addAssignment(Assignment $assignment): void
    {
        $this->access->authenticatedUserId();
        $this->faculty($assignment->sectionId);
        $this->transactions->run(function () use ($assignment): void {
            $this->registration->lockSection($assignment->sectionId);
            $actor = $this->faculty($assignment->sectionId);
            $this->repository->addAssignment($assignment);
            $this->audit->record($actor, "assignment.created", $assignment->id);
            $this->sameFaculty($assignment->sectionId, $actor);
        });
    }

    /** @return array<string, mixed> */
    public function assignment(EntityId $id): array
    {
        $this->access->authenticatedUserId();
        $assignment = $this->repository->assignment($id);
        $this->faculty($assignment->sectionId);

        return $this->assignmentData($assignment);
    }

    /** @return array<string, mixed> */
    private function assignmentData(Assignment $assignment): array
    {
        return [
            "id" => $assignment->id->value,
            "section_id" => $assignment->sectionId->value,
            "title" => $assignment->title,
            "possible_hundredths" => $assignment->possibleHundredths,
            "bonus_hundredths" => $assignment->bonusHundredths,
            "score_limit_hundredths" => $assignment->possibleHundredths + $assignment->bonusHundredths,
            "due_on" => $assignment->dueOn->format("Y-m-d"),
            "revision" => $this->assignmentRevision($assignment),
        ];
    }

    /** Faculty worksheet: current indexed rows only, with no academic replay or write lock.
     * @return array<string, mixed>
     */
    public function scoreRoster(
        EntityId $id,
        string $search = "",
        string $state = "all",
        ?EntityId $after = null,
    ): array {
        $this->access->authenticatedUserId();
        $assignment = $this->repository->assignment($id);
        $actor = $this->faculty($assignment->sectionId);
        if (
            !mb_check_encoding($search, "UTF-8") ||
            mb_strlen($search) > 100 ||
            preg_match('/[\x00-\x1F\x7F]/', $search) ||
            !in_array($state, ["all", "pending", "scored", "excused"], true)
        ) {
            throw new ValidationException([
                ["field" => "search", "message" => "Use a student name or ID and a valid score filter."],
            ]);
        }
        $rows = $this->repository->scoreRoster($assignment, trim($search), $state, $after, 51);
        $more = count($rows) > 50;
        $rows = array_slice($rows, 0, 50);
        $this->sameFaculty($assignment->sectionId, $actor);
        return [
            "assignment" => $this->assignmentData($assignment),
            "items" => $rows,
            "next_after" => $more ? $rows[49]["enrollment_id"] : null,
        ];
    }

    public function editAssignment(
        EntityId $id,
        string $title,
        int $possible,
        DateTimeImmutable $due,
        string $revision,
        int $bonus = 0,
    ): void {
        $this->access->authenticatedUserId();
        $initial = $this->repository->assignment($id);
        $this->faculty($initial->sectionId);
        $this->transactions->run(function () use (
            $id,
            $initial,
            $title,
            $possible,
            $due,
            $revision,
            $bonus,
        ): void {
            $this->registration->lockSection($initial->sectionId);
            $actor = $this->faculty($initial->sectionId);
            $current = $this->repository->assignment($id);
            if (!hash_equals($this->assignmentRevision($current), $revision)) {
                throw new ConcurrentModificationException("Reload the assignment before editing.");
            }
            $changed = new Assignment($id, $current->sectionId, $title, $possible, $due, $bonus);
            if (($possible === 0) !== ($current->possibleHundredths === 0)) {
                $settings = $this->repository->calculation($current->sectionId);
                if ($possible === 0) {
                    $this->requireUnprotectedBonus($id, $settings);
                }
                if ($settings["mode"] === "weighted" && ($settings["weights"][$id->value] ?? 0) > 0) {
                    throw new ValidationException([
                        [
                            "field" => "possible_hundredths",
                            "message" => "Set this assignment's weight to zero and rebalance regular weights " .
                                "in Gradebook setup before changing between regular and bonus-only work.",
                        ],
                    ]);
                }
            }
            if (($this->repository->highestScore($id) ?? 0) > $possible + $bonus) {
                throw new ValidationException([
                    [
                        "field" => "possible_hundredths",
                        "message" =>
                            "Possible points plus the bonus limit cannot be lower than a recorded earned score.",
                    ],
                ]);
            }
            $this->repository->saveAssignment($changed);
            $this->audit->record($actor, "assignment.updated", $id);
            $this->sameFaculty($current->sectionId, $actor);
            if ($possible === 0) {
                $this->requireUnprotectedBonus($id, $this->repository->calculation($current->sectionId));
            }
        });
    }

    private function requireUnprotectedBonus(EntityId $id, array $settings): void
    {
        foreach ($settings['categories'] as $category) {
            if (in_array($id->value, $category['protected_assignments'] ?? [], true)) {
                throw new ValidationException([[
                    'field' => 'possible_hundredths',
                    'message' => \Codefy\Framework\Helpers\trans(
                        'Remove automatic-drop protection in Gradebook setup before changing '
                        . 'this assignment to bonus-only work.'
                    ),
                ]]);
            }
        }
    }

    private function assignmentRevision(Assignment $assignment): string
    {
        return hash(
            "sha256",
            json_encode(
                [
                    $assignment->id->value,
                    $assignment->sectionId->value,
                    $assignment->title,
                    $assignment->possibleHundredths,
                    $assignment->bonusHundredths,
                    $assignment->dueOn->format("Y-m-d"),
                ],
                JSON_THROW_ON_ERROR,
            ),
        );
    }

    public function score(
        EntityId $assignmentId,
        EntityId $student,
        ?int $earned,
        int $expectedVersion,
        ?bool $excused = null,
        ?string $assignmentRevision = null,
        ?EntityId $enrollmentId = null,
    ): void {
        $this->access->authenticatedUserId();
        $initial = $this->repository->assignment($assignmentId);
        $this->faculty($initial->sectionId);
        $this->transactions->run(function () use (
            $assignmentId,
            $initial,
            $student,
            $earned,
            $expectedVersion,
            $excused,
            $assignmentRevision,
            $enrollmentId,
        ): void {
            $enrollment = $this->enrolled($student, $initial->sectionId);
            if ($enrollmentId !== null && $enrollment->id->value !== $enrollmentId->value) {
                throw new ConcurrentModificationException(
                    "The registration changed. Refresh the worksheet before saving.",
                );
            }
            $assignment = $this->repository->assignment($assignmentId);
            $actor = $this->faculty($assignment->sectionId);
            if (
                $assignmentRevision !== null &&
                !hash_equals($this->assignmentRevision($assignment), $assignmentRevision)
            ) {
                throw new ConcurrentModificationException(
                    "The assignment changed. Refresh the worksheet before saving.",
                );
            }
            $current = $this->repository->scoreRecord($assignmentId, $student, $enrollment->id);
            $score = new AssignmentScore(
                $assignmentId,
                $student,
                $earned,
                $assignment->possibleHundredths,
                $assignment->bonusHundredths,
                $excused ?? ($current["excused"] ?? false),
            );
            $this->repository->score($score, $enrollment->id, $expectedVersion);
            $action =
                $score->excused === ($current["excused"] ?? false)
                    ? "assignment.graded"
                    : ($score->excused
                        ? "assignment.excused"
                        : "assignment.included");
            $this->audit->record($actor, $action, $assignmentId);
            $this->sameFaculty($assignment->sectionId, $actor);
        });
    }

    /** @return array<string,mixed> */
    public function gradeChoices(
        EntityId $student,
        EntityId $section,
        ?EntityId $assignment = null,
        ?EntityId $expectedEnrollment = null,
    ): array {
        $enrollment = $this->gradeEnrollment($student, $section, $expectedEnrollment);
        return $this->credits->choices($student, $section, $enrollment->id, $assignment);
    }
    /** @return array<string,mixed> */
    public function reviewFinalGrade(
        EntityId $student,
        EntityId $section,
        EntityId $grade,
        int $version,
        ?EntityId $assignment = null,
        #[\SensitiveParameter] string $reason = "",
        ?string $effective = null,
        bool $gradeEvidence = false,
        ?string $courseworkRevision = null,
        ?EntityId $expectedEnrollment = null,
        bool $initialOnly = false,
        bool $reconcileQuantities = false,
        ?int $attemptedMilli = null,
    ): array {
        $enrollment = $this->gradeEnrollment($student, $section, $expectedEnrollment);
        return $this->credits->review(
            $student,
            $section,
            $enrollment->id,
            $grade,
            $version,
            $assignment,
            $reason,
            $effective,
            $gradeEvidence,
            $courseworkRevision,
            $initialOnly,
            $reconcileQuantities,
            $attemptedMilli,
        );
    }
    /** @return array<string,mixed> */
    public function commitFinalGrade(
        EntityId $student,
        EntityId $section,
        #[\SensitiveParameter] string $token,
    ): array {
        return $this->credits->commit($student, $section, $token);
    }

    /** @return array<string,mixed> */
    public function finalGradeReceipt(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        EntityId $operation,
    ): array {
        return $this->credits->finalGradeReceipt($student, $section, $enrollment, $operation);
    }

    /** Internal command convenience; browser writes use explicit reviewed tokens. */
    public function finalGrade(
        EntityId $student,
        EntityId $section,
        EntityId $gradeId,
        int $expectedVersion,
        ?EntityId $assignment = null,
        #[\SensitiveParameter] string $reason = "",
        ?string $effective = null,
    ): void {
        $review = $this->reviewFinalGrade(
            $student,
            $section,
            $gradeId,
            $expectedVersion,
            $assignment,
            $reason,
            $effective,
        );
        $this->commitFinalGrade($student, $section, $review["review_token"]);
    }
    /** @return array<string,mixed> */
    public function gradeHistory(
        EntityId $student,
        EntityId $section,
        EntityId $expectedEnrollment,
        ?string $cursor = null,
    ): array {
        $actor = $this->access->authenticatedUserId();
        $canReview = $this->historyAccess($student, $section, $actor);
        $enrollment =
        $this->registration->enrollment($student, $section) ??
        throw new \Domain\Shared\Exception\RecordNotFoundException("Current enrollment not found.");
        if ($expectedEnrollment->value !== $enrollment->id->value) {
            throw new ConcurrentModificationException("The registration changed. Reload the grading record.");
        }
        $history = $this->credits->history($student, $section, $enrollment->id, $cursor);
        $stillAuthorized = $this->historyAccess($student, $section, $actor);
        if ($expectedEnrollment->value !== $this->registration->enrollment($student, $section)?->id->value) {
            throw new ConcurrentModificationException('The registration changed. Reload the grading record.');
        }

        return $history + [
            'student_id' => $student->value,
            'section_id' => $section->value,
            'enrollment_id' => $expectedEnrollment->value,
            'can_review_scores' => $canReview && $stillAuthorized,
        ];
    }

    private function historyAccess(EntityId $student, EntityId $section, EntityId $actor): bool
    {
        if ($this->access->authenticatedUserId()->value !== $actor->value) {
            throw new AccessDeniedException('The grade history reader changed.');
        }
        $person = $this->admissions->person($this->admissions->student($student)->personId);
        try {
            $faculty = $this->faculty($section);
        } catch (AccessDeniedException) {
            if (
                $person->ownerUserId?->value !== $actor->value
                && $this->access->requirePermission('sis:student:read')->value !== $actor->value
            ) {
                throw new AccessDeniedException('The grade history reader changed.');
            }
            return false;
        }
        if ($faculty->value !== $actor->value) {
            throw new AccessDeniedException('The grade history reader changed.');
        }
        return true;
    }

    /** @return array<string,mixed> */
    public function acceptedScores(
        EntityId $student,
        EntityId $section,
        EntityId $enrollment,
        EntityId $credit,
        int $decision,
        ?int $page = null,
        ?EntityId $assignmentId = null,
    ): array {
        $actor = $this->faculty($section);
        if ($assignmentId !== null && $page !== null) {
            throw new \InvalidArgumentException('Choose a saved score page or an assignment reference.');
        }
        if ($assignmentId === null) {
            $page ??= 1;
        }
        return $this->transactions->run(function () use (
            $student,
            $section,
            $enrollment,
            $credit,
            $decision,
            $page,
            $assignmentId,
            $actor,
        ): array {
            $this->registration->lockStudent($student);
            $this->registration->lockSection($section);
            $check = function () use ($student, $section, $enrollment, $actor): void {
                if ($this->faculty($section)->value !== $actor->value) {
                    throw new AccessDeniedException('The grading authority changed.');
                }
                if ($this->registration->enrollment($student, $section)?->id->value !== $enrollment->value) {
                    throw new ConcurrentModificationException('The registration changed. Reload the grading record.');
                }
            };
            $check();
            $evidence = $this->credits->acceptedCoursework($student, $section, $enrollment, $credit, $decision);
            $scores = $evidence->facts['scores'];
            $total = count($scores);
            if ($assignmentId !== null) {
                $selected = array_filter($scores, static fn(array $row): bool => $row[0] === $assignmentId->value);
                if (count($selected) > 1) {
                    throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
                }
            } else {
                if ($page < 1 || $page > (int) ceil($total / 25)) {
                    throw new RecordNotFoundException();
                }
                $selected = array_slice($scores, ($page - 1) * 25, 25);
            }
            $items = [];
            foreach ($selected as $row) {
                [$assignment, $possible, $bonus, $earned, $excused, $version] = $row;
                $items[] = [
                    'assignment_id' => $assignment,
                    'possible_hundredths' => $possible,
                    'bonus_hundredths' => $bonus,
                    'earned_hundredths' => $earned,
                    'excused' => $excused,
                    'version' => $version,
                ];
            }
            $this->audit->record($actor, 'gradebook.accepted_scores_read', $credit);
            $check();
            return [
                'student_id' => $student->value,
                'section_id' => $section->value,
                'enrollment_id' => $enrollment->value,
                'credit_id' => $credit->value,
                'decision' => $decision,
                'page' => $page,
                ...($assignmentId === null ? [] : ['assignment_id' => $assignmentId->value]),
                'total' => $total,
                'items' => $items,
            ];
        });
    }

    private function gradeEnrollment(
        EntityId $student,
        EntityId $section,
        ?EntityId $expectedEnrollment = null,
    ): Enrollment {
        $this->access->authenticatedUserId();
        try {
            $this->faculty($section);
        } catch (\Domain\Shared\Exception\AccessDeniedException) {
            $this->access->requirePermission("sis:gradebook:amend");
            $this->access->requirePermission("sis:student:read");
        }
        $enrollment = $this->registration->enrollment($student, $section);
        if ($enrollment === null) {
            throw new \Domain\Shared\Exception\RecordNotFoundException("Enrollment not found.");
        }
        if ($expectedEnrollment !== null && $expectedEnrollment->value !== $enrollment->id->value) {
            throw new ConcurrentModificationException("The registration changed. Reload the grading record.");
        }
        return $enrollment;
    }

    /** Working attendance only; official academic decisions remain separate.
     * @return array{status:string,revision:string}
     */
    public function attendance(
        EntityId $student,
        EntityId $section,
        DateTimeImmutable $on,
        string $status,
        ?string $revision = null,
        ?EntityId $enrollmentId = null,
    ): array {
        $this->attendanceRequest($section, $status);
        return $this->transactions->run(function () use (
            $student,
            $section,
            $on,
            $status,
            $revision,
            $enrollmentId,
        ): array {
            [$enrollment, $actor] = $this->attendanceScope($student, $section, $on, $enrollmentId);
            $current = $this->repository->attendanceRecord($section, $student, $enrollment->id, $on->format("Y-m-d"));
            if ($current !== null && $revision === null && $current["status"] === $status) {
                $this->sameFaculty($section, $actor);
                return ["status" => "recorded", "revision" => $this->attendanceRevision($current)];
            }
            if (
                ($current !== null &&
                    ($revision === null || !hash_equals($this->attendanceRevision($current), $revision))) ||
                ($current === null && $revision !== null)
            ) {
                throw new ConcurrentModificationException(
                    "Reload attendance before changing an existing mark.",
                );
            }
            $this->repository->attendance(
                $section,
                $student,
                $enrollment->id,
                $on->format("Y-m-d"),
                $status,
                (int) ($current["version"] ?? 0),
            );
            $this->audit->record($actor, "attendance.recorded", $enrollment->id);
            $this->sameFaculty($section, $actor);
            return [
                "status" => "recorded",
                "revision" => $this->attendanceRevision(
                    $this->repository->attendanceRecord($section, $student, $enrollment->id, $on->format("Y-m-d")),
                ),
            ];
        });
    }

    /**
     * The mark attendance() recorded, in the shape it returned. It repeats the write's request,
     * enrollment, date and teaching-staff checks under the same locks and records nothing.
     *
     * @return array{status: string, revision: string}
     */
    public function recordedAttendance(
        EntityId $student,
        EntityId $section,
        DateTimeImmutable $on,
        string $status,
        ?EntityId $enrollmentId = null,
    ): array {
        $this->attendanceRequest($section, $status);
        return $this->transactions->run(function () use ($student, $section, $on, $status, $enrollmentId): array {
            [$enrollment, $actor] = $this->attendanceScope($student, $section, $on, $enrollmentId);
            $current = $this->repository->attendanceRecord($section, $student, $enrollment->id, $on->format("Y-m-d"));
            if ($current === null) {
                throw new RecordNotFoundException(trans("This attendance mark was not recorded."));
            }
            if ($current["status"] !== $status) {
                throw new ConcurrentModificationException(
                    "Reload attendance before changing an existing mark.",
                );
            }
            $this->sameFaculty($section, $actor);
            return ["status" => "recorded", "revision" => $this->attendanceRevision($current)];
        });
    }

    private function attendanceRequest(EntityId $section, string $status): void
    {
        $this->access->authenticatedUserId();
        if (!in_array($status, ["present", "absent", "late", "excused"], true)) {
            throw new ValidationException([
                ["field" => "status", "message" => "Choose a valid attendance mark."],
            ]);
        }
        $this->faculty($section);
    }

    /** @return array{Enrollment, EntityId} */
    private function attendanceScope(
        EntityId $student,
        EntityId $section,
        DateTimeImmutable $on,
        ?EntityId $enrollmentId,
    ): array {
        $enrollment = $this->enrolled($student, $section);
        if ($enrollmentId !== null && $enrollmentId->value !== $enrollment->id->value) {
            throw new ConcurrentModificationException("The registration changed. Refresh the register.");
        }
        $this->assertAttendanceDate($on, $this->registration->term($enrollment->termId));
        return [$enrollment, $this->faculty($section)];
    }

    /** The final-grade decision commitFinalGrade() recorded, as its store receipt; records nothing.
     * @return array{operation_id:string,first_version:int,last_version:int,event_ids:list<string>}
     */
    public function committedFinalGrade(
        EntityId $student,
        EntityId $section,
        #[\SensitiveParameter] string $token,
    ): array {
        return $this->credits->committed($student, $section, $token);
    }

    /** One dated, paged class register. No marks or roster are inferred when the date is absent.
     * @return array<string,mixed>
     */
    public function attendanceRoster(
        EntityId $section,
        ?DateTimeImmutable $on = null,
        string $search = "",
        string $state = "all",
        ?EntityId $after = null,
    ): array {
        $this->access->authenticatedUserId();
        $actor = $this->faculty($section);
        if (
            !mb_check_encoding($search, "UTF-8") ||
            mb_strlen($search) > 100 ||
            preg_match('/[\x00-\x1F\x7F]/', $search) ||
            !in_array($state, ["all", "unmarked", "present", "absent", "late", "excused"], true)
        ) {
            throw new ValidationException([
                ["field" => "search", "message" => "Use a student name or ID and a valid attendance filter."],
            ]);
        }
        $term = $this->registration->term($this->registration->section($section)->termId);
        if ($on !== null) {
            $this->assertAttendanceDate($on, $term);
        }
        $rows =
        $on === null
        ? []
        : $this->repository->attendanceRoster(
            $section,
            $on->format("Y-m-d"),
            trim($search),
            $state,
            $after,
            51,
        );
        $more = count($rows) > 50;
        $rows = array_slice($rows, 0, 50);
        foreach ($rows as &$row) {
            $row["revision"] = $row["id"] === null ? null : $this->attendanceRevision($row);
            unset($row["id"], $row["held_on"], $row["version"]);
        }
        unset($row);
        $this->sameFaculty($section, $actor);
        return [
            "term" => [
                "starts_on" => $term->dates->start->format("Y-m-d"),
                "ends_on" => $term->dates->end?->format("Y-m-d"),
            ],
            "held_on" => $on?->format("Y-m-d"),
            "items" => $rows,
            "next_after" => $more ? $rows[49]["enrollment_id"] : null,
        ];
    }

    private function assertAttendanceDate(DateTimeImmutable $on, \Domain\Registration\Term $term): void
    {
        $date = $on->format("Y-m-d");
        if ($date < $term->dates->start->format("Y-m-d") || $date > $term->dates->end?->format("Y-m-d")) {
            throw new ValidationException([
                ["field" => "held_on", "message" => "Choose a class date within this section's term."],
            ]);
        }
    }

    /** @return list<array<string, mixed>> */
    public function scores(EntityId $studentId, EntityId $section): array
    {
        return $this->scoreOverview($studentId, $section)["items"];
    }

    /** Scores and feedback use the same bounded assignment/score result and calculation settings.
     * @return array<string, mixed>
     */
    public function scoreOverview(
        EntityId $studentId,
        EntityId $section,
        ?EntityId $expectedEnrollment = null,
    ): array {
        [$enrollment, $institutionalId] = $this->readStudentSection($studentId, $section, $expectedEnrollment);
        $scores = $this->repository->scores(
            $studentId,
            $section,
            $enrollment->id,
            limit: GradebookCalculation::LIMIT + 1,
        );
        if (count($scores) > GradebookCalculation::LIMIT) {
            throw new ValidationException([
                [
                    "field" => "weights",
                    "message" => "This gradebook exceeds the 500-assignment calculation limit.",
                ],
            ]);
        }
        $settings = $this->comparisonPolicies->resolve($this->repository->calculation($section));
        $calculation = $this->calculation($settings, $scores);
        $summary = $calculation->summarize($scores);
        $summary["grade_policy"] = $settings["grade_policy"];
        $summary['grade_policy_context'] = new \Domain\Gradebook\ValueObject\GradeComparisonPolicyReference(
            $settings['grade_policy_reference'],
        )->describe();
        $dropped = array_fill_keys(
            array_column($summary["dropped_assignments"] ?? [], "assignment_id"),
            true,
        );
        foreach ($scores as &$score) {
            $score["institutional_id"] = $institutionalId;
            $score += $calculation->assignmentPresentation($score["assignment_id"]);
            $score["dropped"] = isset($dropped[$score["assignment_id"]]);
        }
        unset($score);

        return ["items" => $scores, "summary" => $summary];
    }

    /** @return array<string, mixed> */
    public function scorePage(
        EntityId $student,
        EntityId $section,
        ?EntityId $after = null,
        ?EntityId $expectedEnrollment = null,
    ): array {
        [$enrollment] = $this->readStudentSection($student, $section, $expectedEnrollment);
        $rows = $this->repository->scores($student, $section, $enrollment->id, $after, 51);
        $more = count($rows) > 50;
        $rows = array_slice($rows, 0, 50);
        $settings = $this->comparisonPolicies->resolve($this->repository->calculation($section));
        $bonus = $settings["mode"] === "weighted"
        ? $this->repository->bonusAssignmentIds($section, array_keys($settings["weights"]))
        : array_column(
            array_filter($rows, static fn(array $row): bool => $row["possible_hundredths"] === 0),
            "assignment_id",
        );
        $calculation = new GradebookCalculation(
            $settings["mode"],
            $settings["weights"],
            $settings["categories"],
            $bonus,
        );
        foreach ($rows as &$row) {
            $row["assignment_revision"] = $this->assignmentRevision(new Assignment(
                new EntityId($row["assignment_id"]),
                $section,
                $row["title"],
                $row["possible_hundredths"],
                new DateTimeImmutable($row["due_on"]),
                $row["bonus_hundredths"],
            ));
            $row += $calculation->assignmentPresentation($row["assignment_id"]);
        }
        unset($row);

        return [
            "items" => $rows,
            "next_after" => $more ? (string) $rows[49]["assignment_id"] : null,
        ];
    }

    /** @return array<string, mixed> */
    public function attendanceHistory(
        EntityId $student,
        EntityId $section,
        ?EntityId $after = null,
        ?EntityId $expectedEnrollment = null,
    ): array {
        [$enrollment] = $this->readStudentSection($student, $section, $expectedEnrollment);
        $term = $this->registration->term($enrollment->termId);
        $rows = $this->repository->attendancePage($section, $student, $enrollment->id, $after, 51);
        $more = count($rows) > 50;
        $rows = array_slice($rows, 0, 50);
        foreach ($rows as &$row) {
            $row["revision"] = $this->attendanceRevision($row);
        }
        unset($row);

        return [
            "term" => [
                "starts_on" => $term->dates->start->format("Y-m-d"),
                "ends_on" => $term->dates->end?->format("Y-m-d"),
            ],
            "items" => $rows,
            "counts" => $this->repository->attendanceCounts($section, $student, $enrollment->id),
            "next_after" => $more ? (string) $rows[49]["id"] : null,
        ];
    }

    /** @return array{Enrollment, string} */
    private function readStudentSection(
        EntityId $studentId,
        EntityId $section,
        ?EntityId $expectedEnrollment = null,
    ): array {
        $actor = $this->access->authenticatedUserId();
        $person = $this->admissions->person($this->admissions->student($studentId)->personId);
        if ($person->ownerUserId?->value !== $actor->value) {
            $this->faculty($section);
        }
        $enrollment = $this->registration->enrollment($studentId, $section);
        if ($expectedEnrollment !== null && $expectedEnrollment->value !== $enrollment?->id->value) {
            throw new ConcurrentModificationException("The registration changed. Reload the grading record.");
        }
        if ($enrollment === null) {
            throw new DomainException("The student is not registered for this section.");
        }
        return [$enrollment, $person->institutionalId->value];
    }

    /** @param array<string, mixed> $row */
    private function attendanceRevision(array $row): string
    {
        return hash(
            "sha256",
            json_encode(
                [
                    (string) $row["id"],
                    (string) $row["held_on"],
                    (string) $row["status"],
                    (int) $row["version"],
                ],
                JSON_THROW_ON_ERROR,
            ),
        );
    }

    private function faculty(EntityId $section): EntityId
    {
        return $this->access->requireOwnerOrPermission(
            $this->registration->section($section)->teachingOwnerFor($this->access->authenticatedUserId()),
            "sis:gradebook:manage",
        );
    }

    private function enrolled(EntityId $student, EntityId $section): Enrollment
    {
        $this->registration->lockStudent($student);
        $this->registration->lockSection($section);
        $enrollment = $this->registration->enrollment($student, $section);
        if ($enrollment === null || !$enrollment->status->isEnrolled()) {
            throw new DomainException("An active enrollment is required.");
        }

        return $enrollment;
    }
    private function sameFaculty(EntityId $section, EntityId $actor): void
    {
        if ($this->faculty($section)->value !== $actor->value) {
            throw new \Domain\Shared\Exception\AccessDeniedException(
                "The teaching staff account changed. Reload this task.",
            );
        }
    }
}
