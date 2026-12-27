<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Service;

use Domain\DegreeAudit\ValueObject\GroupWorkEligibility;
use Domain\DegreeAudit\Exception\AllocationBudgetExhaustedException;
use Domain\DegreeAudit\ValueObject\AllocationProblem;
use Domain\DegreeAudit\ValueObject\AllocationPreparation;
use Domain\DegreeAudit\ValueObject\AllocationResult;
use Domain\DegreeAudit\ValueObject\AcademicWorkEvidence;
use Domain\DegreeAudit\ValueObject\AuditCalculationPolicy;
use Domain\DegreeAudit\ValueObject\CourseGroupReuse;
use Domain\DegreeAudit\ValueObject\GroupAverageGpa;
use Domain\DegreeAudit\ValueObject\GroupCourseSequences;
use Domain\DegreeAudit\ValueObject\GroupCreditLimits;
use Domain\DegreeAudit\ValueObject\PolicyAttempt;
use Domain\DegreeAudit\ValueObject\RepeatCreditPolicy;
use Domain\DegreeAudit\ValueObject\TransferGpaPolicy;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use JsonException;
use Domain\DegreeAudit\ValueObject\RequirementCreditOrigin;
use Domain\DegreeAudit\ValueObject\RequirementGradeFloor;
use Domain\DegreeAudit\ValueObject\CourseMatchStatus;

/** Structural group review for supplied verified current work, not full degree completion. */
final readonly class GroupAllocationEvaluator
{
    public function __construct(
        private CourseMatchEvaluator $matches,
        private AcademicPolicyEvaluator $credits,
        private CourseAllocationPlanner $planner,
        private AllocationGapAnalyzer $gaps,
        private RuleAllocationCompiler $rules,
        private AllocationCoverageReview $coverage,
    ) {
    }

    /**
     * @param list<array<string,mixed>> $work
     * @param array<string,mixed> $requirements
     * @param array<string,mixed> $effective
     * @param list<array<string,mixed>> $eligibility Complete captured saved-rule decisions for this work.
     * @param array<string,array{term_id:?string,starts_on:?string,ends_on:?string}> $periods Recorded periods
     *     of the work that required course sequences compare; work without one stays in review.
     * @return array<string,mixed>
     * @throws JsonException
     */
    public function evaluate(
        #[\SensitiveParameter] array $work,
        #[\SensitiveParameter] array $requirements,
        #[\SensitiveParameter] array $effective,
        #[\SensitiveParameter] array $eligibility = [],
        #[\SensitiveParameter] array $periods = [],
    ): array {
        return $this->prepare($work, $requirements, $effective, $eligibility, $periods)->review();
    }

    /**
     * Build normalized choices once, without searching or exposing partial placements.
     * @param list<array<string,mixed>> $work
     * @param array<string,mixed> $requirements
     * @param array<string,mixed> $effective
     * @param list<array<string,mixed>> $eligibility
     * @param array<string,array{term_id:?string,starts_on:?string,ends_on:?string}> $periods
     * @throws JsonException
     */
    public function prepare(
        #[\SensitiveParameter] array $work,
        #[\SensitiveParameter] array $requirements,
        #[\SensitiveParameter] array $effective,
        #[\SensitiveParameter] array $eligibility = [],
        #[\SensitiveParameter] array $periods = [],
    ): AllocationPreparation {
        if (count($work) > 200) {
            throw new AllocationBudgetExhaustedException();
        }
        $observed = [];
        foreach ($work as $item) {
            $attempt = PolicyAttempt::fromAcademicWork($item);
            if (isset($observed[$attempt->id->value])) {
                throw new CorruptHistoryException();
            }
            $observed[$attempt->id->value] = AcademicWorkEvidence::fromAttempt($attempt);
        }
        $labels = [];
        $namedMemberships = [];
        $cardRules = [];
        $restrictedGroups = [];
        $gradeRestrictedGroups = [];
        $averageRules = [];
        $creditLimits = [];
        $sequenceRules = [];
        $issues = [];
        $reuse = $requirements["definition"]["policies"]["group_reuse"] ?? null;
        $sharing = is_string($reuse) ? CourseGroupReuse::tryFrom($reuse) : null;
        $policy = AuditCalculationPolicy::fromRequirements($requirements);
        if ($sharing === null || $policy->credit === null || $requirements["group_details"] === []) {
            return new AllocationPreparation(null, static fn(?AllocationResult $result): array => [
                "outcome" => "needs_review",
                "groups" => [],
                "records" => [],
                "issues" => ["policy_unknown"],
            ]);
        }
        foreach ($requirements["group_details"] as $id => $group) {
            $d = $group["definition"];
            $e = $effective["groups"][$id];
            foreach ($d['rules'] as $rule) {
                $origin = RequirementCreditOrigin::fromRule($rule);
                $cardRules[$id][$rule['id']] = $rule;
                $hasGradeFloor = (RequirementGradeFloor::fromRule($rule)->pointsMilli ?? 0) > 0;
                if ($hasGradeFloor) {
                    $gradeRestrictedGroups[$id] = true;
                }
                if ($origin !== RequirementCreditOrigin::Any || $hasGradeFloor) {
                    $restrictedGroups[$id] = true;
                }
                if (!isset($rule['eligibility'])) {
                    foreach ($rule['course_ids'] as $course) {
                        $namedMemberships[$id][$course][] = $rule['id'];
                    }
                }
            }
            $averageMinimum = $e["min_gpa_milli"] ?? $d["min_gpa_milli"] ?? 0;
            // Only the earlier course-group format's average stays unsupported: it predates the retained
            // requirement type and grading context. Current groups evaluate their average below.
            if ($averageMinimum > 0 && !isset($d["requirement_type"])) {
                $issues["group_average_gpa_unsupported"] = true;
            } elseif (isset($d["requirement_type"]) && ($d["min_gpa_milli"] ?? null) !== null) {
                $averageRules[$id] = [
                    'required_milli' => $averageMinimum,
                    'published_milli' => $d["min_gpa_milli"],
                ];
            }
            if (isset($d["requirement_type"])) {
                $limits = GroupCreditLimits::fromGroup($d, $e);
                if ($limits !== null) {
                    $creditLimits[$id] = $limits;
                }
                if (($d["sequences"] ?? []) !== []) {
                    $sequenceRules[$id] = $d["sequences"];
                }
            }
            $labels[$id] = [
                "id" => $id,
                "name" => $d["name"],
                "version_id" => $group["version_id"],
                "requirement_type" => $d["requirement_type"] ?? "credits",
                "rules" => $d["rules"],
                "courses" => $group["course_details"],
                "required_credits_milli" => $e["min_credits_milli"],
                "required_courses" => $e["min_courses"] ?? 0,
                "minimum_grade_points_milli" => $e["min_course_grade_points_milli"] ?? null,
                ...($averageMinimum > 0 && !isset($d["requirement_type"])
                    ? ["minimum_average_gpa_milli" => $averageMinimum] : []),
                ...(($d['work_eligibility']['max_age_months_at_pursuit_start'] ?? null) !== null
                    || ($d['work_eligibility']['completed_since_pursuit_start'] ?? false))
                    ? ['work_eligibility_context' => new GroupWorkEligibility($d['work_eligibility'])
                        ->recencyContext($effective['pursuit_started_on'] ?? null)] : [],
                ...($d['work_eligibility']['max_age_months_at_evaluation'] ?? null) !== null
                    ? ['work_evaluation_context' => new GroupWorkEligibility($d['work_eligibility'])
                        ->evaluationContext($effective['evaluated_on'] ?? null)] : [],
                ...isset($d["work_eligibility"])
                    ? ["work_eligibility" => $d["work_eligibility"]]
                    : [],
                "waived_courses" => array_values(
                    array_intersect(
                        array_column($d["courses"], "course_id"),
                        $effective["waived_course_ids"],
                    ),
                ),
                "placements" => [],
                "gaps" => null,
                "coverage" => null,
                'course_review' => null,
            ];
        }
        if ($issues !== []) {
            return new AllocationPreparation(null, static fn(?AllocationResult $result): array => [
                "outcome" => "unsupported",
                "groups" => array_values($labels),
                "records" => [],
                "issues" => array_keys($issues),
            ]);
        }
        $namedRequirements = $requirements;
        $compiled = $this->rules->compile($work, $requirements, $effective, $eligibility);
        $requirements = $compiled['requirements'];
        $issues = array_fill_keys($compiled['issues'], true);
        $groups = [];
        foreach ($requirements['group_details'] as $id => $group) {
            $groups[] = [
                'id' => $id,
                'min_credits_milli' => $effective['groups'][$id]['min_credits_milli'],
                'min_courses' => $effective['groups'][$id]['min_courses'] ?? 0,
                'rules' => array_map(static function (array $rule): array {
                    unset($rule['credit_origin'], $rule['min_course_grade_points_milli']);
                    return $rule;
                }, $group['definition']['rules']),
            ] + (isset($creditLimits[$id]) ? ['credit_limits' => $creditLimits[$id]->caps()] : []);
            $label = $labels[$id] ?? throw new CorruptHistoryException();
            $label['courses'] = $group['course_details'];
            foreach ($label['rules'] as &$rule) {
                if (isset($rule['eligibility'])) {
                    $rule['course_ids'] = $requirements['rule_course_ids'][$id][$rule['id']];
                }
            }
            unset($rule);
            $labels[$id] = $label;
        }
        if (($effective["substitution_conflicts"] ?? []) !== []) {
            $issues["approval_conflict"] = true;
        }
        $resources = [];
        $records = [];
        $pairs = [];
        $candidates = [];
        $candidateMemberships = [];
        $items = $this->matches->allocation($work, $requirements, $effective);
        $byWork = array_column($work, null, 'id');
        $sequenceResults = [];
        if ($sequenceRules !== []) {
            [$items, $sequenceResults, $sequenceIssue] = $this->sequences(
                $items,
                $sequenceRules,
                $byWork,
                $effective,
                $periods,
            );
            if ($sequenceIssue) {
                $issues['sequence_order_unknown'] = true;
            }
        }
        foreach ($items as $item) {
            $id = $item["id"];
            $records[$id] = $observed[$id] + [
                "id" => $id,
                "course_code" => $item["course_code"],
                "course_title" => $item["course_title"],
                "term_code" => ($item['term_label_retained'] ?? false) ? ($item['term_code'] ?? null) : null,
                "term_label_retained" => $item['term_label_retained'] ?? false,
                "attempted_milli" => $item['attempted_milli'],
                "grading_republication_verified" =>
                    isset($requirements['identical_grading_publications'][$item['grade']['scale_version_id'] ?? '']),
                "statuses" => in_array($item['course_id'], $effective['excluded_course_ids'] ?? [], true)
                    ? ['component_excluded' => true] : [],
                "uses" => [],
                "preferred_group_id" => $effective["placements"][$item["course_id"]]["group_id"] ?? null,
            ];
            foreach ($item["requirement_matches"] as $match) {
                $status = $match["status"];
                $records[$id]["statuses"][$status] = true;
                if (
                    in_array(
                        $status,
                        [
                            "grade_unknown",
                            "course_version_unknown",
                            "course_version_differs",
                            "scale_unknown",
                            "scale_differs",
                            "approval_conflict",
                            "origin_unknown",
                            'transfer_institution_unknown',
                            "completion_date_unknown",
                            'pursuit_start_unknown',
                            'evaluation_date_unknown',
                        ],
                        true,
                    )
                ) {
                    $issues[$status] = true;
                }
                if ($status !== "candidate") {
                    continue;
                }
                $key = $item["course_id"] . ":" . $match["group_id"] . ":" . $match["required_course_id"];
                if (
                    isset($requirements['rule_memberships'][$match['group_id']]) ||
                    isset($restrictedGroups[$match['group_id']])
                ) {
                    $memberships = array_merge(
                        $namedMemberships[$match['group_id']][$match['required_course_id']] ?? [],
                        isset($requirements['rule_memberships'][$match['group_id']])
                            ? ($requirements['rule_memberships'][$match['group_id']][$id]
                                ?? throw new CorruptHistoryException()) : [],
                    );
                    $allowed = [];
                    foreach ($memberships as $rule) {
                        $status = $this->matches->cardStatus(
                            $item,
                            $cardRules[$match['group_id']][$rule],
                            $requirements['grade_scale'] ?? null,
                            $requirements['identical_grading_publications'] ?? [],
                        );
                        if ($status === null) {
                            $allowed[] = $rule;
                        } elseif (
                            in_array($status, [CourseMatchStatus::GradeUnknown,
                            CourseMatchStatus::ScaleUnknown, CourseMatchStatus::ScaleDiffers], true)
                        ) {
                            $issues[$status->value] = true;
                        }
                    }
                    $memberships = $allowed;
                    if ($memberships === [] && isset($restrictedGroups[$match['group_id']])) {
                        $reason = 'requirement_origin_excluded';
                        if (isset($gradeRestrictedGroups[$match['group_id']])) {
                            $reason = 'requirement_grade_insufficient';
                        }
                        $records[$id]['statuses'][$reason] = true;
                        continue;
                    }
                    sort($memberships, SORT_STRING);
                    $candidateMemberships[$key][$id] = $memberships;
                }
                $pairs[$key] = $match + ["actual_course_id" => $item["course_id"]];
                $candidates[$key][] = PolicyAttempt::fromAcademicWork($item);
            }
        }
        $evidence = [];
        $groupCandidates = [];
        $evidenceCount = 0;
        $contributionCount = 0;
        $satisfiedPreferences = [];
        foreach ($candidates as $key => $attempts) {
            $pair = $pairs[$key];
            $memberships = $candidateMemberships[$key] ?? null;
            $selected = [];
            $policyEvidence = [];
            foreach ($this->pools($attempts, $policy, $memberships) as $pool) {
                $options = $pool['options'];
                $evidenceCount += array_sum(array_map(count(...), $options));
                $contributionCount += count($pool['rule_credits_milli'] ?? []);
                if ($evidenceCount > 20000 || $contributionCount > 20000) {
                    throw new AllocationBudgetExhaustedException();
                }
                $course = $pair['actual_course_id'];
                $preferredWork = $effective['placements'][$course]['work_id'] ?? null;
                if ($preferredWork !== null) {
                    foreach ($options as $option) {
                        $policyEvidence += array_fill_keys($option, true);
                    }
                    // Restrict already policy-ranked alternatives. Filtering attempts before repeat
                    // ranking could incorrectly promote a smaller award or drop all-eligible credit.
                    $options = array_values(array_filter(
                        $options,
                        static fn(array $ids): bool => in_array($preferredWork, $ids, true),
                    ));
                    if ($options === []) {
                        continue;
                    }
                    $satisfiedPreferences[$course] = true;
                }
                $choice = [
                    'group_id' => $pair['group_id'],
                    'target_course_id' => $pair['required_course_id'],
                    'credits_milli' => $pool['credits_milli'],
                    'work_ids' => $options[0],
                ] + (isset($pool['rule_credits_milli']) ? ['rule_credits_milli' => $pool['rule_credits_milli']] : []);
                if (isset($creditLimits[$pair['group_id']])) {
                    $categories = null;
                    foreach ($options as $option) {
                        $amounts = $creditLimits[$pair['group_id']]->categories(array_map(
                            static fn(string $workId): array => $byWork[$workId] ?? throw new CorruptHistoryException(),
                            $option,
                        ));
                        if ($categories !== null && $categories !== $amounts) {
                            // Tied attempts that differ in grading basis or origin: which applies decides the count.
                            $issues['credit_limit_alternatives_differ'] = true;
                        }
                        $categories ??= $amounts;
                    }
                    $choice['limited_credits_milli'] = $categories ?? throw new CorruptHistoryException();
                }
                foreach ($options as $option) {
                    foreach ($option as $candidate) {
                        $groupCandidates[$pair['group_id']][$candidate] = true;
                    }
                }
                $resources[$course]['course_id'] = $course;
                $resources[$course]['choices'][] = $choice;
                $evidence[$key . $this->contributionKey($choice)] = $options;
                array_push($selected, ...array_merge(...$options));
                if ($pair['dynamic_target'] ?? false) {
                    $representative = $records[$options[0][0]];
                    $labels[$pair['group_id']]['courses'][$pair['required_course_id']] = [
                        'code' => $representative['course_code'], 'title' => $representative['course_title'],
                        'credits_milli' => $pool['credits_milli'],
                    ];
                }
            }
            foreach ($attempts as $attempt) {
                if (!in_array($attempt->id->value, $selected, true)) {
                    $record = $records[$attempt->id->value] ?? throw new CorruptHistoryException();
                    $status = isset($policyEvidence[$attempt->id->value]) &&
                    isset($effective['placements'][$pair['actual_course_id']]['work_id'])
                    ? 'placement_work_not_selected' : 'repeat_not_selected';
                    $record['statuses'][$status] = true;
                    $records[$attempt->id->value] = $record;
                }
            }
        }
        foreach ($effective['placements'] ?? [] as $course => $preference) {
            if (isset($preference['work_id']) && !isset($satisfiedPreferences[$course])) {
                $issues['preferred_work_unavailable'] = true;
            }
        }
        $problem = $issues === [] ? new AllocationProblem(
            $groups,
            array_values($resources),
            $sharing,
            $effective['waived_course_ids'],
        ) : null;
        return new AllocationPreparation($problem, function (#[\SensitiveParameter] ?AllocationResult $planned) use (
            $problem,
            $labels,
            $records,
            $issues,
            $pairs,
            $evidence,
            $namedRequirements,
            $items,
            $effective,
            $averageRules,
            $groupCandidates,
            $work,
            $creditLimits,
            $sequenceRules,
            $sequenceResults,
        ): array {
            $outcome = 'needs_review';
            $competition = null;
            $averageIssue = null;
            if ($problem !== null) {
                foreach ($this->gaps->analyze($problem) as $id => $report) {
                    $labels[$id]["gaps"] = $report;
                }
                $planned ??= $this->planner->plan($problem);
                $outcome = $planned->outcome->value;
                if ($outcome === "infeasible") {
                    $competition = $this->gaps->competition(
                        $problem,
                        reproduceFourGroupLimit: $effective['reproduce_four_group_limit'] ?? false,
                    );
                }
                [$averages, $averageIssue] = $this->averages(
                    $averageRules,
                    $outcome === 'feasible' ? $planned->placements : null,
                    $evidence,
                    $groupCandidates,
                    $work,
                    $namedRequirements,
                );
                foreach ($averages as $id => $average) {
                    $labels[$id]['average_gpa'] = $average;
                }
                if ($averageIssue !== null) {
                    // A group average below its minimum, or one that cannot be decided, means the coverage
                    // plan is not a complete placement: keep the existing rule of no speculative placements.
                    $outcome = $averageIssue === 'below' ? 'infeasible' : 'needs_review';
                }
            }
            if ($problem === null) {
                foreach ($this->averages($averageRules, null, [], [], $work, $namedRequirements)[0] as $id => $a) {
                    $labels[$id]['average_gpa'] = $a;
                }
            }
            if ($averageIssue === 'review') {
                $issues['group_average_gpa_review'] = true;
            }
            if ($problem !== null && $averageIssue === null) {
                foreach ($this->coverage->review($problem, $planned) as $id => $coverage) {
                    $ordered = [];
                    $retainedRules = $labels[$id]['rules'] ?? throw new CorruptHistoryException();
                    foreach ($retainedRules as $rule) {
                        $ordered[$rule['id']] = $coverage['rules'][$rule['id']];
                    }
                    $coverage['rules'] = $ordered;
                    $labels[$id]['coverage'] = $coverage;
                }
                foreach ($planned->placements as $placement) {
                    $key =
                    $placement["course_id"] .
                    ":" .
                    $placement["group_id"] .
                    ":" .
                    $placement["target_course_id"];
                    $pair = $pairs[$key];
                    $options = $evidence[$key . $this->contributionKey($placement)];
                    $workLabel = $records[$options[0][0]];
                    $labels[$placement["group_id"]]["placements"][] =
                        [
                            "course_id" => $placement["course_id"],
                            "course_code" => $workLabel["course_code"],
                            "course_title" => $workLabel["course_title"],
                            "target_course_id" => $placement["target_course_id"],
                            "target_code" =>
                                $pair["dynamic_target"] ?? false
                                    ? $workLabel["course_code"]
                                    : $pair["required_course_code"],
                            "target_title" =>
                                $pair["dynamic_target"] ?? false
                                    ? $workLabel["course_title"]
                                    : $pair["required_course_title"],
                            "via_substitution" => $pair["via_substitution"],
                            "credits_milli" => $placement["credits_milli"],
                            "work_options" => $options,
                        ] +
                        (isset($placement["rule_credits_milli"])
                            ? ["rule_credits_milli" => $placement["rule_credits_milli"]]
                            : []);
                    if ($pair["dynamic_target"] ?? false) {
                        $labels[$placement["group_id"]]["courses"][
                            $placement["target_course_id"]
                        ] = [
                            "code" => $workLabel["course_code"],
                            "title" => $workLabel["course_title"],
                            "credits_milli" => $placement["credits_milli"],
                        ];
                    }
                    foreach ($options as $option) {
                        foreach ($option as $id) {
                            $record = $records[$id] ?? throw new CorruptHistoryException();
                            $record["uses"][] = [
                                "group_id" => $placement["group_id"],
                                "alternative" => count($options) > 1,
                            ];
                            $records[$id] = $record;
                        }
                    }
                }
            }
            foreach ($creditLimits as $id => $limits) {
                $placed = null;
                if ($outcome === 'feasible' && $planned !== null) {
                    $placed = array_values(array_filter(
                        $planned->placements,
                        static fn(array $placement): bool => $placement['group_id'] === $id,
                    ));
                }
                $labels[$id]['credit_limits'] = $limits->review($placed, $this->eligibleCategories($problem, $id));
            }
            foreach ($sequenceRules as $id => $sequences) {
                $labels[$id]['sequences'] = $this->sequenceLabels(
                    $sequences,
                    $sequenceResults[$id] ?? [],
                    $namedRequirements['group_details'][$id]['course_details'] ?? [],
                    $effective['groups'][$id] ?? [],
                    $effective['waived_course_ids'] ?? [],
                );
            }
            foreach ($records as &$record) {
                $record["statuses"] = array_keys($record["statuses"]);
                sort($record["statuses"], SORT_STRING);
            }
            unset($record);
            $courseReviews = $this->matches->namedReview(
                $namedRequirements,
                $items,
                array_values($labels),
                $effective['waived_course_ids'],
                $outcome === 'feasible',
            );
            foreach ($labels as $groupId => &$label) {
                $label['course_review'] = $courseReviews[$groupId];
                $courseLabels = $label['courses'] ?? throw new CorruptHistoryException();
                ksort($courseLabels, SORT_STRING);
                $label['courses'] = $courseLabels;
            }
            unset($label);
            ksort($issues, SORT_STRING);
            return [
                "outcome" => $outcome,
                "competition" => $competition,
                "groups" => array_values($labels),
                "records" => array_values($records),
                "issues" => array_keys($issues),
            ];
        });
    }

    /**
     * Apply each group's required course sequences to the work matched to its second course. Work completed out
     * of order cannot count in that group; work whose order cannot be verified keeps the review open.
     * @param list<array<string,mixed>> $items
     * @param array<string,list<array<string,mixed>>> $rules
     * @param array<string,array<string,mixed>> $work
     * @param array<string,mixed> $effective
     * @param array<string,array<string,mixed>> $periods
     * @return array{0:list<array<string,mixed>>,1:array<string,array<string,list<string>>>,2:bool}
     */
    private function sequences(
        #[\SensitiveParameter] array $items,
        array $rules,
        #[\SensitiveParameter] array $work,
        #[\SensitiveParameter] array $effective,
        #[\SensitiveParameter] array $periods,
    ): array {
        $completed = [];
        foreach ($work as $item) {
            $grade = $item['grade'] ?? null;
            if (
                ($item['basis'] ?? null) !== 'audit' && !in_array($item['status'] ?? null, ['V', 'W', 'D'], true) &&
                is_array($grade) && ($grade['passes'] ?? false) === true && ($item['completed_milli'] ?? 0) > 0
            ) {
                $completed[$item['course_id']][] = $item['id'];
            }
        }
        $waivedCourses = array_fill_keys($effective['waived_course_ids'] ?? [], true);
        $results = [];
        $unknown = false;
        foreach ($items as &$item) {
            foreach ($item['requirement_matches'] as &$match) {
                if ($match['status'] !== CourseMatchStatus::Candidate->value) {
                    continue;
                }
                foreach ($rules[$match['group_id']] ?? [] as $sequence) {
                    if ($sequence['then_course_id'] !== $match['required_course_id']) {
                        continue;
                    }
                    $first = $sequence['first_course_id'];
                    if (
                        ($effective['groups'][$match['group_id']]['sequence:' . $sequence['id']] ?? null) === 0 ||
                        isset($waivedCourses[$first])
                    ) {
                        continue;
                    }
                    // An approved substitute satisfies the first course wherever that course is required.
                    $replacement = isset($effective['substitution_conflicts'][$first])
                    ? null : ($effective['substitutions'][$first]['course_id'] ?? null);
                    $firsts = [
                        ...$completed[$first] ?? [],
                        ...($replacement === null ? [] : $completed[$replacement] ?? []),
                    ];
                    $result = GroupCourseSequences::evaluate(
                        $periods[$item['id']] ?? null,
                        array_map(static fn(string $id): ?array => $periods[$id] ?? null, $firsts),
                        $sequence['same_term'],
                    );
                    $results[$match['group_id']][$sequence['id']][] = $result;
                    if ($result === GroupCourseSequences::NOT_FOLLOWED) {
                        $match['status'] = CourseMatchStatus::SequenceNotFollowed->value;
                        break;
                    }
                    if ($result === GroupCourseSequences::UNKNOWN) {
                        $unknown = true;
                    }
                }
            }
            unset($match);
        }
        unset($item);
        return [$items, $results, $unknown];
    }

    /**
     * One explanation per required sequence: course labels, the same-term choice and what applied.
     * @param list<array<string,mixed>> $sequences
     * @param array<string,list<string>> $results
     * @param array<string,array<string,mixed>> $courses
     * @param array<string,mixed> $group The student's effective group requirements.
     * @param list<string> $waivedCourses
     * @return list<array<string,mixed>>
     */
    private function sequenceLabels(
        array $sequences,
        array $results,
        array $courses,
        array $group,
        array $waivedCourses,
    ): array {
        $labels = [];
        foreach ($sequences as $sequence) {
            $first = $courses[$sequence['first_course_id']] ?? throw new CorruptHistoryException();
            $then = $courses[$sequence['then_course_id']] ?? throw new CorruptHistoryException();
            $outcomes = $results[$sequence['id']] ?? [];
            $labels[] = [
                'id' => $sequence['id'],
                'first_code' => $first['code'],
                'first_title' => $first['title'],
                'then_code' => $then['code'],
                'then_title' => $then['title'],
                'same_term' => $sequence['same_term'],
                'status' => match (true) {
                    ($group['sequence:' . $sequence['id']] ?? null) === 0,
                    in_array($sequence['first_course_id'], $waivedCourses, true) => 'waived',
                    in_array(GroupCourseSequences::MET, $outcomes, true) => 'met',
                    in_array(GroupCourseSequences::UNKNOWN, $outcomes, true) => 'needs_review',
                    $outcomes !== [] => 'not_followed',
                    default => 'not_applicable',
                },
            ];
        }
        return $labels;
    }

    /**
     * Optimistic category totals of every eligible choice in one group: the most each course could add.
     * @return array{pass_fail:int,transfer:int,both:int}
     */
    private function eligibleCategories(?AllocationProblem $problem, string $group): array
    {
        $totals = ['pass_fail' => 0, 'transfer' => 0, 'both' => 0];
        foreach ($problem?->courses ?? [] as $course) {
            $most = ['pass_fail' => 0, 'transfer' => 0, 'both' => 0];
            foreach ($course['choices'] as $choice) {
                if ($choice['group_id'] !== $group) {
                    continue;
                }
                foreach ($most as $category => $amount) {
                    $most[$category] = max($amount, $choice['limited_credits_milli'][$category] ?? 0);
                }
            }
            foreach ($most as $category => $amount) {
                $totals[$category] += $amount;
            }
        }
        return $totals;
    }

    /**
     * Review each current group's minimum average GPA against the established placement.
     * @param array<string,array{required_milli:int,published_milli:int}> $rules
     * @param list<array<string,mixed>>|null $placements Null when no complete placement exists.
     * @param array<string,list<list<string>>> $evidence
     * @param array<string,array<string,bool>> $candidates
     * @param list<array<string,mixed>> $work
     * @param array<string,mixed> $requirements
     * @return array{0:array<string,array<string,mixed>>,1:?string} Reviews by group, and 'below' or 'review'.
     * @throws JsonException
     */
    private function averages(
        array $rules,
        ?array $placements,
        #[\SensitiveParameter] array $evidence,
        #[\SensitiveParameter] array $candidates,
        #[\SensitiveParameter] array $work,
        #[\SensitiveParameter] array $requirements,
    ): array {
        $byId = array_column($work, null, 'id');
        $options = [];
        foreach ($placements ?? [] as $placement) {
            $key = $placement['course_id'] . ':' . $placement['group_id'] . ':' . $placement['target_course_id'];
            $options[$placement['group_id']][] = $evidence[$key . $this->contributionKey($placement)]
            ?? throw new CorruptHistoryException();
        }
        $reviews = [];
        $issue = null;
        foreach ($rules as $id => $rule) {
            $review = GroupAverageGpa::review(
                $rule['required_milli'],
                $rule['published_milli'],
                $placements === null ? null : ($options[$id] ?? []),
                array_keys($candidates[$id] ?? []),
                $byId,
                $requirements['grade_scale'] ?? null,
                $requirements['identical_grading_publications'] ?? [],
                AuditCalculationPolicy::fromRequirements($requirements)->transferGpa
                    === TransferGpaPolicy::IncludeEligible,
            );
            $reviews[$id] = $review;
            if ($review['status'] === GroupAverageGpa::BELOW_MINIMUM) {
                $issue = 'below';
            } elseif ($review['status'] === GroupAverageGpa::UNKNOWN && $placements !== null) {
                $issue ??= 'review';
            }
        }
        return [$reviews, $issue];
    }

    /**
     * Highest eligible awards with different rule memberships are distinct placement alternatives.
     * All-eligible awards form one pool, retaining only each card's own eligible earned credits.
     * @param list<PolicyAttempt> $attempts
     * @param array<string,list<string>>|null $memberships
     * @return list<array{credits_milli:int,options:list<list<string>>,rule_credits_milli?:array<string,int>}>
     */
    private function pools(
        #[\SensitiveParameter] array $attempts,
        AuditCalculationPolicy $policy,
        #[\SensitiveParameter] ?array $memberships = null,
    ): array {
        $sets = [];
        $byId = [];
        foreach ($attempts as $attempt) {
            $byId[$attempt->id->value] = $attempt;
            $signature = $memberships !== null && $policy->credit === RepeatCreditPolicy::HighestEarned
            ? implode(':', $memberships[$attempt->id->value]) : '';
            $sets[$signature][] = $attempt;
        }
        ksort($sets, SORT_STRING);
        $pools = [];
        foreach ($sets as $set) {
            $result = $this->credits->evaluate($set, $policy);
            if ($result->earnedMilli === null || count($result->creditPools) !== 1) {
                throw new CorruptHistoryException();
            }
            $pool = $result->creditPools[0];
            $options = array_column($pool['options'], 'work_ids');
            sort($options, SORT_REGULAR);
            $entry = ['credits_milli' => $pool['credits_milli'], 'options' => $options];
            if ($memberships !== null) {
                $expected = null;
                foreach ($options as $option) {
                    $contributions = [];
                    foreach ($option as $work) {
                        foreach ($memberships[$work] as $rule) {
                            $contributions[$rule] = ($contributions[$rule] ?? 0) + $byId[$work]->earnedMilli;
                        }
                    }
                    ksort($contributions, SORT_STRING);
                    if ($expected !== null && $contributions !== $expected) {
                        throw new CorruptHistoryException();
                    }
                    $expected = $contributions;
                }
                $entry['rule_credits_milli'] = $expected ?? throw new CorruptHistoryException();
            }
            $pools[] = $entry;
        }
        return $pools;
    }

    /**
     * @param array<string,mixed> $choice
     * @throws JsonException
     */
    private function contributionKey(#[\SensitiveParameter] array $choice): string
    {
        return ':' . hash('sha256', json_encode($choice['rule_credits_milli'] ?? null, JSON_THROW_ON_ERROR));
    }
}
