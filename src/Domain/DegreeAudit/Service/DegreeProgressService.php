<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Service;

use Domain\Catalog\ValueObject\ComponentSelectionRules;
use Domain\DegreeAudit\Exception\AllocationBudgetExhaustedException;
use Domain\Catalog\ValueObject\ComponentCourseSharing;
use Domain\DegreeAudit\ValueObject\AcademicInputStatus;
use Domain\DegreeAudit\ValueObject\DegreeProgressDetails;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StudentRecordRepository;
use Domain\Student\Service\StudentSpecializationService;
use InvalidArgumentException;
use Domain\Shared\Service\Clock;
use Domain\DegreeAudit\ValueObject\GroupWorkEligibility;

/** Current general minimums and structural placement from one authorized, bounded input boundary. */
final readonly class DegreeProgressService implements DegreeProgressReader
{
    public function __construct(
        private AcademicInputService $inputs,
        private StudentRequirementsService $requirements,
        private RequirementAdjustmentService $adjustments,
        private DegreeProgressEvaluator $evaluator,
        private StudentRecordRepository $students,
        private UnitOfWork $transactions,
        private StudentSpecializationService $specializations,
        private CombinedAllocationEvaluator $combined,
        private Clock $clock,
    ) {
    }

    /** Internal budget only; HTTP requests cannot supply scope, thresholds or replay allowances.
     * @return array<string,mixed>
     */
    public function preview(EntityId $student, EntityId $assignment, ?HistoryReadBudget $budget = null): array
    {
        return $this->read(
            $student,
            $assignment,
            fn() => $this->requirements->authorizeRead($student, $assignment),
            fn(HistoryReadBudget $budget): array => $this->adjustments->allocationContext(
                $student,
                $assignment,
                $budget,
            ),
            $budget,
        );
    }

    /** Independent retained component review; no cross-component allocation or exception inference.
     * @return array<string,mixed>
     */
    public function specialization(
        EntityId $student,
        EntityId $assignment,
        EntityId $specialization,
        ?HistoryReadBudget $budget = null,
    ): array {
        $actor = $this->specializations->authorizeRead($student, $assignment);
        return $this->read(
            $student,
            $assignment,
            fn() => $this->specializations->authorizeRead($student, $assignment, $actor),
            function (HistoryReadBudget $budget) use ($student, $assignment, $specialization): array {
                $context = $this->adjustments->allocationContext($student, $assignment, $budget, $specialization);
                $requirements = $context["requirements"];
                return $context + [
                    "effective_minimums" => $context["effective_minimums"],
                    "context_fields" =>
                        $requirements === null
                            ? []
                            : [
                                "mode" => "assigned_specialization",
                                "specialization" => $requirements["specialization"],
                                "program_code" => $requirements["context"]["program_code"],
                                "program_title" => $requirements["context"]["program_title"],
                            ],
                ];
            },
            $budget,
        ) + ["mode" => "assigned_specialization"];
    }

    /** Staff combined review of exact assigned components; no graduation or retained-result decision.
     * @return array<string,mixed>
     */
    public function combined(EntityId $student, EntityId $assignment, ?HistoryReadBudget $budget = null): array
    {
        return $this->curriculumProgress($student, $assignment, true, $budget);
    }

    /** @return array<string,mixed> */
    public function student(EntityId $student, EntityId $assignment, ?HistoryReadBudget $budget = null): array
    {
        return $this->curriculumProgress($student, $assignment, false, $budget);
    }

    /** Internal protected capture; never route or serialize its data directly. */
    public function capture(
        EntityId $student,
        EntityId $assignment,
        HistoryReadBudget $budget,
        ?string $evaluatedOn = null,
    ): array {
        $data = $this->curriculumProgress($student, $assignment, true, $budget, true, $evaluatedOn);
        return $data["basis"] ??
        throw new \Domain\Shared\Exception\ValidationException([
                [
                    "field" => "progress",
                    "message" =>
                        "Record a complete bounded review of the selected published curriculum first.",
                ],
            ]);
    }

    /** Explicit internal reproduction; ordinary recorded readers return the original accepted summary. */
    public function verifySnapshot(
        \Domain\DegreeAudit\ValueObject\DegreeProgressSnapshot $snapshot,
    ): bool {
        $d = $snapshot->data;
        $student = new EntityId($d["student_id"]);
        $pursuit = new EntityId($d["pursuit_id"]);
        $actor = $this->specializations->authorizeRead($student, $pursuit);
        return $this->transactions->run(function () use (
            $snapshot,
            $d,
            $student,
            $pursuit,
            $actor,
        ): bool {
            $this->students->lock($student);
            $this->specializations->authorizeRead($student, $pursuit, $actor);
            $result = $this->combined->evaluate(
                new \Domain\DegreeAudit\ValueObject\AcademicInputSet(
                    AcademicInputStatus::from($d["result"]["input_status"]),
                    $d["inputs"],
                    $d["source_references"],
                ),
                $snapshot->reproductionComponents(),
                ComponentCourseSharing::from($d["sharing"]),
                new HistoryReadBudget(),
            );
            $this->specializations->authorizeRead($student, $pursuit, $actor);
            return $snapshot->matchesResult(DegreeProgressDetails::calculation($result));
        });
    }

    private function describeAlternatives(array $alternatives, array $work): array
    {
        return array_map(
            static fn(array $course): array => $course + ['has_work' => isset($work[$course['course_id']])],
            $alternatives,
        );
    }

    /** @return array<string,mixed> */
    private function curriculumProgress(
        EntityId $student,
        EntityId $assignment,
        bool $staff,
        ?HistoryReadBudget $budget,
        bool $capture = false,
        ?string $evaluationDate = null,
    ): array {
        $actor = $staff
        ? $this->specializations->authorizeRead($student, $assignment)
        : $this->specializations->authorizeProgressRead($student, $assignment);
        $authorize = fn() => $staff
            ? $this->specializations->authorizeRead($student, $assignment, $actor)
            : $this->specializations->authorizeProgressRead($student, $assignment, $actor);
        try {
            $result = $this->transactions->run(function () use (
                $student,
                $assignment,
                $budget,
                $staff,
                $authorize,
                $capture,
                $evaluationDate,
            ): array {
                $this->students->lock($student);
                $authorize();
                $budget ??= new HistoryReadBudget();
                $evaluatedOn = $evaluationDate ?? $this->clock->now()->format("Y-m-d");
                $all = $this->adjustments->curriculumContext($student, $assignment, $budget);
                foreach ($all["components"] as &$component) {
                    $component["effective"] = GroupWorkEligibility::atEvaluation(
                        $component["requirements"],
                        $component["effective"],
                        $evaluatedOn,
                    );
                }
                unset($component);
                $degree = $all["degree"];
                if ($degree["requirements"] === null) {
                    return ["status" => "needs_selection"];
                }
                $specializations = $all["specializations"];
                $selected = $specializations["selection"]["specialization_ids"] ?? [];
                if (
                    array_key_exists(
                        "kind_limits",
                        $specializations["program"]["specializations"] ?? [],
                    )
                ) {
                    try {
                        new ComponentSelectionRules(
                            $specializations["program"]["specializations"]["kind_limits"],
                        )->selection(
                            $specializations["program"]["specializations"]["offered"],
                            $selected,
                        );
                        new \Domain\Catalog\ValueObject\ComponentExclusions(
                            $specializations['program']['specializations']['component_exclusions'] ?? []
                        )->selection($specializations['program']['specializations']['offered'], $selected);
                    } catch (\Domain\Shared\Exception\ValidationException) {
                        return [
                            "status" => "needs_review",
                            "issues" => ["component_selection_missing"],
                        ];
                    }
                }

                if (
                    !$staff &&
                    $selected === [] &&
                    $all["routes"] === [] &&
                    ($specializations["program"]["specializations"]["effective"]["minimum"] ?? 0) === 0
                ) {
                    $inputs = $this->inputs->collect($student, $assignment, $budget);
                    if ($inputs->status === AcademicInputStatus::Limited) {
                        throw new HistoryReadLimitException();
                    }
                    if ($inputs->status === AcademicInputStatus::Inconsistent) {
                        throw new CorruptHistoryException();
                    }
                    $r = $degree["requirements"];
                    $component = $all['components'][0];
                    $progress = $this->evaluator->evaluate($inputs, $r, $component['effective'], $budget);
                    return DegreeProgressDetails::describe($progress, $component, $inputs->items) + [
                        'approved_alternatives' => $this->describeAlternatives(
                            $all['approved_alternatives'][$r['version_id']] ?? [],
                            array_fill_keys(array_column($inputs->items, 'course_id'), true),
                        ),
                        "context" => [
                            "name" => $r["definition"]["name"],
                            "version" => $r["version"],
                            "academic_year_code" => $r["context"]["academic_year_code"],
                            "cohort_changed" => $degree["cohort_changed"],
                            "group_reuse" => $r["definition"]["policies"]["group_reuse"] ?? null,
                            ...isset(
                                $r['program_publication']['definition']['classifications']['additional_departments'],
                            )
                                ? ['program_ownership' => \Domain\Catalog\ValueObject\ProgramClassifications::fromArray(
                                    $r['program_publication']['definition']['classifications'],
                                )->ownership()] : [],
                        ],
                    ];
                }
                if ($degree["cohort_changed"] || $specializations["cohort_changed"]) {
                    return ["status" => "needs_review", "issues" => ["cohort_changed"]];
                }
                $r = $degree["requirements"];
                $program = $specializations["program"];
                if (
                    $program === null ||
                    $r["program_version_id"] === null ||
                    $r["program_version_id"] !== $specializations["scope"]["program_version_id"]
                ) {
                    return ["status" => "needs_review", "issues" => ["program_publication_unknown"]];
                }
                $sharing = ComponentCourseSharing::tryFrom($program["specializations"]["component_sharing"] ?? "");
                if ($sharing === null) {
                    return ["status" => "needs_review", "issues" => ["sharing_policy_unknown"]];
                }
                $selected = $specializations["selection"]["specialization_ids"] ?? [];
                if (
                    count($selected) < $program["specializations"]["effective"]["minimum"] ||
                    array_diff($selected, array_keys($specializations["requirements"])) !== []
                ) {
                    return ["status" => "needs_review", "issues" => ["specialization_requirements_missing"]];
                }
                if ($all["routing_changed"]) {
                    return ["status" => "needs_review", "issues" => ["component_routing_changed"]];
                }
                $components = $all["components"];
                $inputs = $this->inputs->collect($student, $assignment, $budget);
                if ($inputs->status === AcademicInputStatus::Limited) {
                    throw new HistoryReadLimitException();
                }
                if ($inputs->status === AcademicInputStatus::Inconsistent) {
                    throw new CorruptHistoryException();
                }
                $result = $this->combined->evaluate($inputs, $components, $sharing, $budget);
                if ($capture && ($result["status"] ?? null) === "review") {
                    $basis = [
                        "student_id" => $student->value,
                        "pursuit_id" => $assignment->value,
                        "as_of_date" => $evaluatedOn,
                        "sharing" => $sharing->value,
                        "context_hash" => $all["context_hash"],
                        "adjustment_version" => $all["adjustment_version"],
                        "components" => $components,
                        "inputs" => $inputs->items,
                        "source_references" => $inputs->references,
                        "result" => DegreeProgressDetails::calculation($result),
                        'shortage_search' => \Domain\DegreeAudit\ValueObject\DegreeProgressSnapshot::SHORTAGE_SEARCH,
                        'saved_rule_evidence' =>
                            \Domain\DegreeAudit\ValueObject\DegreeProgressSnapshot::SAVED_RULE_EVIDENCE,
                    ];
                    return ["basis" => $basis];
                }
                if (!$staff) {
                    $work = array_fill_keys(array_column($inputs->items, 'course_id'), true);
                    foreach ($result['components'] ?? [] as $index => $component) {
                        $version = $component['progress']['context']['requirements_version_id'];
                        $result['components'][$index]['progress']['approved_alternatives'] =
                            $this->describeAlternatives($all['approved_alternatives'][$version] ?? [], $work);
                    }
                }
                return DegreeProgressDetails::combined($result, $components, $inputs->items);
            });
        } catch (HistoryReadLimitException | AllocationBudgetExhaustedException) {
            $result = ["status" => "limited"];
        } catch (CorruptHistoryException | RecordNotFoundException | InvalidArgumentException) {
            $result = ["status" => "inconsistent"];
        }
        $authorize();
        return $result + ["mode" => isset($result["components"]) || $staff ? "combined_curriculum" : "degree"];
    }

    /** @param \Closure():mixed $authorize
     * @param \Closure(HistoryReadBudget):array<string,mixed> $resolve
     * @return array<string,mixed>
     */
    private function read(
        EntityId $student,
        EntityId $assignment,
        \Closure $authorize,
        \Closure $resolve,
        ?HistoryReadBudget $budget,
    ): array {
        $authorize();
        try {
            return $this->transactions->run(function () use (
                $student,
                $assignment,
                $budget,
                $authorize,
                $resolve,
            ): array {
                $this->students->lock($student);
                $authorize();
                $budget ??= new HistoryReadBudget();
                $evaluatedOn = $this->clock->now()->format("Y-m-d");
                $context = $resolve($budget);
                $requirements = $context["requirements"];
                if ($requirements === null) {
                    $authorize();
                    return ["status" => "needs_selection"];
                }
                $inputs = $this->inputs->collect($student, $assignment, $budget);
                if ($inputs->status === AcademicInputStatus::Limited) {
                    throw new HistoryReadLimitException();
                }
                if ($inputs->status === AcademicInputStatus::Inconsistent) {
                    throw new CorruptHistoryException();
                }
                $effective = GroupWorkEligibility::atEvaluation(
                    $requirements,
                    $context["effective_minimums"],
                    $evaluatedOn,
                );
                $result = DegreeProgressDetails::describe(
                    $this->evaluator->evaluate($inputs, $requirements, $effective, $budget),
                    ['requirements' => $requirements, 'effective' => $effective],
                    $inputs->items,
                );
                $authorize();
                return $result + [
                    "context" => ($context["context_fields"] ?? []) + [
                        "requirements_version_id" => $requirements["version_id"],
                        "version" => $requirements["version"],
                        "name" => $requirements["definition"]["name"],
                        "academic_year_code" => $requirements["context"]["academic_year_code"],
                        "cohort_changed" => $context["cohort_changed"],
                        "group_reuse" => $requirements["definition"]["policies"]["group_reuse"] ?? null,
                        ...isset(
                            $requirements['program_publication']['definition']['classifications'][
                                'additional_departments'
                            ],
                        )
                            ? ['program_ownership' => \Domain\Catalog\ValueObject\ProgramClassifications::fromArray(
                                $requirements['program_publication']['definition']['classifications'],
                            )->ownership()] : [],
                    ],
                ];
            });
        } catch (HistoryReadLimitException | AllocationBudgetExhaustedException) {
            $status = "limited";
        } catch (CorruptHistoryException | RecordNotFoundException | InvalidArgumentException) {
            $status = "inconsistent";
        }
        $authorize();
        return ["status" => $status];
    }
}
