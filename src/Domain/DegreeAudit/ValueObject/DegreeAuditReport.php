<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\ValueObject;

use Domain\Shared\EventSourcing\CorruptHistoryException;

/**
 * A readable degree audit derived only from an already evaluated progress view.
 *
 * It never searches, places or recalculates anything: group status, course rows and what is
 * still needed come from the engine's own placements, gaps and named-course review. It holds
 * course labels, terms, grades and credits only; no person, record or source identifiers.
 *
 * Every course row carries an "explanation": a code and its parameters saying why the course
 * counts, could count, or does not count. Codes come from the same evaluation (placements,
 * per-attempt match statuses and rule checks); views turn them into translated sentences.
 */
final readonly class DegreeAuditReport
{
    public const string COMPLETED = 'completed';
    public const string IN_PROGRESS = 'in_progress';
    public const string NOT_STARTED = 'not_started';
    public const string REVIEW = 'review';

    private const int MAX_ROWS = 400;

    /** Per-attempt match statuses grouped into the explanation codes students and advisors read. */
    private const array EXPLANATIONS = [
        'insufficient_grade' => 'grade_below_minimum',
        'requirement_grade_insufficient' => 'grade_below_minimum',
        'not_passing' => 'not_passing',
        'no_credit' => 'no_credit',
        'audited' => 'audited',
        'dropped' => 'dropped',
        'voided' => 'voided',
        'waived' => 'waived',
        'in_progress' => 'in_progress',
        'origin_excluded' => 'source_rule',
        'requirement_origin_excluded' => 'source_rule',
        'transfer_institution_excluded' => 'source_rule',
        'completed_before_window' => 'time_rule',
        'completed_after_window' => 'time_rule',
        'completed_before_pursuit_start' => 'time_rule',
        'completion_expired' => 'time_rule',
        'completion_too_old' => 'time_rule',
        'component_excluded' => 'reserved_elsewhere',
        'placement_restricted' => 'reserved_elsewhere',
        'sequence_not_followed' => 'sequence_rule',
    ];

    /**
     * Adds a report to each single-curriculum review in a student progress view.
     *
     * @param array<string,mixed> $view A StudentDegreeProgress description.
     * @return array<string,mixed>
     */
    public static function attach(#[\SensitiveParameter] array $view): array
    {
        if (($view['status'] ?? null) !== 'review') {
            return $view;
        }
        if (isset($view['components']) && is_array($view['components'])) {
            foreach ($view['components'] as $index => $component) {
                $report = self::fromProgress($component['progress'] ?? []);
                if ($report !== null) {
                    $view['components'][$index]['progress']['report'] = $report;
                }
            }
            return $view;
        }
        $report = self::fromProgress($view);
        if ($report !== null) {
            $view['report'] = $report;
        }
        return $view;
    }

    /**
     * Adds readable reports to a staff-shaped evaluated review (single or combined) without changing
     * anything else in it. Reports come from the same student-safe description the portal uses.
     *
     * @param array<string,mixed> $review An evaluated review in its internal staff shape.
     * @param bool $test Marks each report as a runtime test of its own tested source, not a record.
     * @return array<string,mixed>
     */
    public static function attachToReview(#[\SensitiveParameter] array $review, bool $test = false): array
    {
        if (($review['status'] ?? null) !== 'review') {
            return $review;
        }
        $view = self::attach(new \Domain\Portal\ValueObject\StudentDegreeProgress($review)->describe());
        $mark = static fn(array $report, array $part): array => $test
            ? $report + ['test' => self::testMarker(is_array($part['context'] ?? null) ? $part['context'] : [])]
            : $report;
        if (isset($review['components']) && is_array($review['components'])) {
            foreach ($review['components'] as $index => $component) {
                $report = $view['components'][$index]['progress']['report'] ?? null;
                if (is_array($report) && is_array($component['progress'] ?? null)) {
                    $review['components'][$index]['progress']['report'] = $mark($report, $component['progress']);
                }
            }
            return $review;
        }
        if (is_array($view['report'] ?? null)) {
            $review['report'] = $mark($view['report'], $review);
        }
        return $review;
    }

    /**
     * Test markers carried on a runtime trial report: the tested source and catalog year only.
     *
     * @param array<string,mixed> $context
     * @return array<string,mixed>
     */
    public static function testMarker(array $context): array
    {
        $source = ($context['test_source'] ?? $context['source'] ?? null) === 'publication' ? 'publication' : 'draft';
        return [
            'source' => $source,
            'academic_year_code' => isset($context['academic_year_code'])
                ? (string) $context['academic_year_code'] : null,
            'version' => $source === 'publication' ? self::int($context['version'] ?? null) : null,
            'exceptions_applied' => ($context['exceptions_applied'] ?? false) === true,
        ];
    }

    /**
     * @param array<string,mixed> $view A single-curriculum StudentDegreeProgress description.
     * @return array<string,mixed>|null
     */
    public static function fromProgress(#[\SensitiveParameter] array $view): ?array
    {
        if (
            ($view['status'] ?? null) !== 'review'
            || !is_array($view['allocation'] ?? null)
            || !is_array($view['records'] ?? null)
            || !is_array($view['minimums'] ?? null)
        ) {
            return null;
        }
        $records = array_values($view['records']);
        $allocation = $view['allocation'];
        $outcome = (string) ($allocation['outcome'] ?? 'needs_review');
        $groups = array_values(is_array($allocation['groups'] ?? null) ? $allocation['groups'] : []);
        $placedIn = self::placedIn($groups);
        $rowCount = 0;
        $reportGroups = [];
        $stillNeeded = [];
        $adjustments = [];
        $placedRecords = [];
        $notes = [];
        foreach ($groups as $group) {
            $built = self::group($group, $outcome, $records, $placedIn, $rowCount, $notes);
            $reportGroups[] = $built['group'];
            array_push($stillNeeded, ...$built['still_needed']);
            array_push($adjustments, ...$built['adjustments']);
            foreach ($built['records'] as $index) {
                $placedRecords[$index] = true;
            }
        }
        $minimums = [];
        $creditCheck = null;
        foreach ($view['minimums'] as $check) {
            if (!is_array($check) || !is_string($check['key'] ?? null)) {
                continue;
            }
            $minimum = [
                'key' => $check['key'],
                'status' => (string) ($check['status'] ?? 'unknown'),
                'required_milli' => self::int($check['required_milli'] ?? null),
                'actual_milli' => self::int($check['actual_minimum_milli'] ?? null),
            ];
            $minimums[] = $minimum;
            if ($check['key'] === 'min_credits_milli') {
                $creditCheck = $minimum;
            }
            if ($minimum['status'] === 'below_minimum' && $minimum['required_milli'] !== null) {
                $stillNeeded[] = [
                    'kind' => 'minimum',
                    'key' => $minimum['key'],
                    'required_milli' => $minimum['required_milli'],
                    'actual_milli' => $minimum['actual_milli'],
                    'shortfall_milli' => $minimum['actual_milli'] === null
                        ? null : max(0, $minimum['required_milli'] - $minimum['actual_milli']),
                ];
            } elseif ($minimum['status'] === 'unknown' && $minimum['required_milli'] !== null) {
                $stillNeeded[] = ['kind' => 'minimum_review', 'key' => $minimum['key']];
            }
        }
        if ($outcome !== 'feasible' && $outcome !== 'infeasible') {
            $stillNeeded[] = ['kind' => 'placement_review', 'outcome' => $outcome];
        }
        $completedGroups = count(array_filter(
            $reportGroups,
            static fn(array $group): bool => $group['status'] === self::COMPLETED,
        ));
        $metMinimums = count(array_filter(
            $minimums,
            static fn(array $check): bool => $check['status'] === 'satisfied',
        ));
        $countedMinimums = count(array_filter(
            $minimums,
            static fn(array $check): bool => $check['status'] !== 'not_required',
        ));
        $items = count($reportGroups) + $countedMinimums;
        $summary = $view['work_summary'] ?? [];
        $progress = [
            'groups_total' => count($reportGroups),
            'groups_completed' => $completedGroups,
            'requirements_total' => $items,
            'requirements_met' => $completedGroups + $metMinimums,
            'requirements_percent' => $items === 0 ? 0
                : intdiv(($completedGroups + $metMinimums) * 100, $items),
            'credits_required_milli' => $creditCheck['required_milli'] ?? null,
            'credits_earned_milli' => $creditCheck['actual_milli'] ?? null,
            'credits_in_progress_milli' => self::int($summary['awaiting_grade_milli'] ?? null),
            'credits_percent' => self::percent(
                $creditCheck['actual_milli'] ?? null,
                $creditCheck['required_milli'] ?? null,
            ),
        ];
        $unused = [];
        if ($outcome === 'feasible') {
            foreach ($records as $index => $record) {
                if (
                    is_array($record)
                    && ($record['academic_state'] ?? null) === 'completed'
                    && ($record['placement'] ?? null) === 'not_used'
                    && !isset($placedRecords[$index])
                    && ++$rowCount <= self::MAX_ROWS
                ) {
                    $row = self::courseRow($record, 'not_applied');
                    $row['explanation'] = $notes[$index] ?? ['code' => 'not_on_any_list'];
                    $unused[] = $row;
                }
            }
        }
        $context = is_array($view['context'] ?? null) ? $view['context'] : [];
        return [
            'program' => [
                'name' => (string) ($context['name'] ?? ''),
                'academic_year_code' => isset($context['academic_year_code'])
                    ? (string) $context['academic_year_code'] : null,
                'version' => self::int($context['version'] ?? null),
                'kind' => ($context['kind'] ?? null) === 'specialization' ? 'specialization' : 'degree',
            ],
            'outcome' => $outcome,
            'placement_established' => $outcome === 'feasible',
            'history_gaps' => ($view['input_status'] ?? null) === 'history_gaps',
            'progress' => $progress,
            'minimums' => $minimums,
            'still_needed' => $stillNeeded,
            'groups' => $reportGroups,
            'unused' => $unused,
            'adjustments' => $adjustments,
            'truncated' => $rowCount > self::MAX_ROWS,
        ];
    }

    /**
     * Record index => names of the groups whose established placement uses it.
     *
     * @param list<array<string,mixed>> $groups
     * @return array<int,list<string>>
     */
    private static function placedIn(array $groups): array
    {
        $placed = [];
        foreach ($groups as $group) {
            foreach ($group['placements'] ?? [] as $placement) {
                foreach ($placement['evidence_options'] ?? [] as $option) {
                    foreach ($option as $index) {
                        if (is_int($index)) {
                            $placed[$index][] = (string) ($group['name'] ?? '');
                        }
                    }
                }
            }
        }
        return $placed;
    }

    /**
     * @param array<string,mixed> $group
     * @param list<mixed> $records
     * @param array<int,list<string>> $placedIn
     * @return array{group:array<string,mixed>,still_needed:list<array<string,mixed>>,
     *     adjustments:list<array<string,mixed>>,records:list<int>}
     */
    private static function group(
        #[\SensitiveParameter] array $group,
        string $outcome,
        #[\SensitiveParameter] array $records,
        array $placedIn,
        int &$rowCount,
        array &$notes,
    ): array {
        $name = (string) ($group['name'] ?? '');
        // Explanations for the "not applied anywhere" list: a surplus match wins over an exclusion.
        $note = static function (int $index, array $explanation) use (&$notes, $name): void {
            $explanation = ['group' => $name] + $explanation;
            $surplus = $explanation['code'] === 'not_needed' && ($notes[$index]['code'] ?? null) !== 'not_needed';
            if (!isset($notes[$index]) || $surplus) {
                $notes[$index] = $explanation;
            }
        };
        $rows = [];
        $used = [];
        $adjustments = [];
        $appliedCredits = 0;
        $appliedCourses = 0;
        $established = $outcome === 'feasible';
        foreach ($group['placements'] ?? [] as $placement) {
            $index = $placement['evidence_options'][0][0] ?? null;
            $record = is_int($index) && is_array($records[$index] ?? null) ? $records[$index] : null;
            foreach ($placement['evidence_options'] ?? [] as $option) {
                foreach ($option as $evidence) {
                    if (is_int($evidence)) {
                        $used[] = $evidence;
                    }
                }
            }
            $credits = self::int($placement['credits_milli'] ?? null) ?? 0;
            $appliedCredits += $credits;
            $appliedCourses++;
            $acceptance = (bool) ($placement['via_course_publication_acceptance'] ?? false);
            $substitution = !$acceptance && (bool) ($placement['via_substitution'] ?? false);
            $row = ($record === null ? [
                'course_code' => (string) ($placement['course_code'] ?? ''),
                'course_title' => (string) ($placement['course_title'] ?? ''),
                'term_code' => null,
                'grade' => null,
                'transfer' => false,
            ] : self::courseRow($record, self::COMPLETED)) + ['status' => self::COMPLETED];
            $row['status'] = self::COMPLETED;
            $row['course_code'] = (string) ($placement['course_code'] ?? $row['course_code']);
            $row['course_title'] = (string) ($placement['course_title'] ?? $row['course_title']);
            $row['credits_milli'] = $credits;
            $row['explanation'] = match (true) {
                $acceptance => [
                    'code' => 'publication_acceptance',
                    'course' => (string) ($placement['target_code'] ?? ''),
                ],
                $substitution => ['code' => 'substituted', 'course' => (string) ($placement['target_code'] ?? '')],
                default => ['code' => 'applied', 'credits_milli' => $credits],
            };
            if ($substitution || $acceptance) {
                $row['fulfills'] = (string) ($placement['target_code'] ?? '');
                $adjustments[] = [
                    'kind' => $acceptance ? 'publication_acceptance' : 'substitution',
                    'group' => $name,
                    'required_course' => (string) ($placement['target_code'] ?? ''),
                    'required_title' => (string) ($placement['target_title'] ?? ''),
                    'used_course' => $row['course_code'],
                    'used_title' => $row['course_title'],
                ];
            }
            if (++$rowCount <= self::MAX_ROWS) {
                $rows[] = $row;
            }
        }
        $inProgress = false;
        $eligible = false;
        $needed = [];
        foreach ($group['course_review'] ?? [] as $target) {
            if (!is_array($target)) {
                continue;
            }
            if ($target['waived'] ?? false) {
                $adjustments[] = [
                    'kind' => 'waiver',
                    'group' => $name,
                    'required_course' => (string) ($target['course_code'] ?? ''),
                    'required_title' => (string) ($target['course_title'] ?? ''),
                ];
                if (++$rowCount <= self::MAX_ROWS) {
                    $rows[] = [
                        'course_code' => (string) ($target['course_code'] ?? ''),
                        'course_title' => (string) ($target['course_title'] ?? ''),
                        'term_code' => null,
                        'grade' => null,
                        'credits_milli' => null,
                        'transfer' => false,
                        'status' => 'waived',
                        'explanation' => ['code' => 'waived'],
                    ];
                }
                continue;
            }
            if (($target['placement'] ?? null) === 'proposed') {
                continue;
            }
            $usable = false;
            foreach ($target['attempts'] ?? [] as $attempt) {
                $index = $attempt['record_index'] ?? null;
                $record = is_int($index) && is_array($records[$index] ?? null) ? $records[$index] : null;
                if ($record === null) {
                    continue;
                }
                $status = (string) ($attempt['status'] ?? '');
                if ($status === CourseMatchStatus::InProgress->value) {
                    $row = self::courseRow($record, self::IN_PROGRESS);
                    $row['explanation'] = ['code' => 'in_progress'];
                    $inProgress = $usable = true;
                } elseif ($status === CourseMatchStatus::Candidate->value) {
                    if ($established && in_array($index, $used, true)) {
                        continue;
                    }
                    $elsewhere = array_values(array_diff($placedIn[$index] ?? [], [$name]));
                    if ($established && $elsewhere !== []) {
                        $row = self::courseRow($record, 'applied_elsewhere');
                        $row['applied_to'] = $elsewhere[0];
                        $row['explanation'] = ['code' => 'used_elsewhere', 'group' => $elsewhere[0]];
                    } elseif ($established) {
                        $row = self::courseRow($record, 'not_needed');
                        $row['explanation'] = ['code' => 'not_needed'];
                        $note($index, $row['explanation']);
                    } else {
                        $row = self::courseRow($record, 'eligible');
                        $row['explanation'] = ['code' => 'eligible'];
                        $eligible = $usable = true;
                    }
                } else {
                    $row = self::courseRow($record, 'not_counted');
                    $row['match_status'] = $status;
                    $row['explanation'] = self::exclusion($status, $record, $group);
                    $note($index, $row['explanation']);
                }
                if ($row['course_code'] !== ($target['course_code'] ?? $row['course_code'])) {
                    $row['fulfills'] = (string) $target['course_code'];
                }
                if (++$rowCount <= self::MAX_ROWS) {
                    $rows[] = $row;
                }
            }
            if (!$usable && !$established && ($target['required'] ?? false)) {
                $needed[] = [
                    'course_code' => (string) ($target['course_code'] ?? ''),
                    'course_title' => (string) ($target['course_title'] ?? ''),
                ];
                if (++$rowCount <= self::MAX_ROWS) {
                    $rows[] = [
                        'course_code' => (string) ($target['course_code'] ?? ''),
                        'course_title' => (string) ($target['course_title'] ?? ''),
                        'term_code' => null,
                        'grade' => null,
                        'credits_milli' => null,
                        'transfer' => false,
                        'status' => 'needed',
                        'explanation' => ['code' => 'needed'],
                    ];
                }
            }
        }
        $checked = [];
        foreach ($group['course_rule_checks'] ?? [] as $check) {
            $index = $check['record_index'] ?? null;
            $record = is_int($index) && is_array($records[$index] ?? null) ? $records[$index] : null;
            $result = $check['outcome'] ?? null;
            // One row per course even when several requirement cards checked it.
            if ($record === null || isset($checked[$index]) || !in_array($result, ['matches', 'unknown'], true)) {
                continue;
            }
            $checked[$index] = true;
            $pending = ($record['academic_state'] ?? null) === 'awaiting_grade';
            if ($result === 'unknown') {
                $row = self::courseRow($record, 'not_counted');
                $row['explanation'] = ['code' => 'needs_review', 'detail' => 'rule_facts_unknown'];
                $note($index, $row['explanation']);
            } elseif ($established) {
                if (in_array($index, $used, true)) {
                    continue;
                }
                $elsewhere = array_values(array_diff($placedIn[$index] ?? [], [$name]));
                if ($elsewhere !== []) {
                    $row = self::courseRow($record, 'applied_elsewhere');
                    $row['applied_to'] = $elsewhere[0];
                    $row['explanation'] = ['code' => 'used_elsewhere', 'group' => $elsewhere[0]];
                } else {
                    $row = self::courseRow($record, 'not_needed');
                    $row['explanation'] = ['code' => 'not_needed'];
                    $note($index, $row['explanation']);
                }
            } else {
                $inProgress = $inProgress || $pending;
                $eligible = $eligible || !$pending;
                $row = self::courseRow($record, $pending ? self::IN_PROGRESS : 'eligible');
                $row['explanation'] = ['code' => $pending ? 'in_progress' : 'eligible'];
            }
            if (++$rowCount <= self::MAX_ROWS) {
                $rows[] = $row;
            }
        }
        $gaps = is_array($group['gaps'] ?? null) ? $group['gaps'] : null;
        $partial = $gaps !== null
        && (($gaps['credit_upper_bound_milli'] ?? 0) > 0 || ($gaps['course_upper_bound'] ?? 0) > 0);
        $status = match (true) {
            $established => self::COMPLETED,
            $outcome !== 'infeasible' => self::REVIEW,
            $inProgress || $eligible || $partial || ($gaps !== null && !$gaps['has_shortfall']) => self::IN_PROGRESS,
            default => self::NOT_STARTED,
        };
        $stillNeeded = [];
        if ($status !== self::COMPLETED) {
            $stillNeeded[] = [
                'kind' => 'group',
                'group' => $name,
                'status' => $status,
                'requirement_type' => ($group['requirement_type'] ?? null) === 'courses' ? 'courses' : 'credits',
                'credit_shortfall_milli' => $gaps === null ? null : self::int($gaps['credit_shortfall_milli'] ?? null),
                'course_shortfall' => $gaps === null ? null : self::int($gaps['course_shortfall'] ?? null),
                'required_credits_milli' => self::int($group['required_credits_milli'] ?? null),
                'required_courses' => self::int($group['required_courses'] ?? null),
                'competing' => $gaps !== null && !$gaps['has_shortfall'],
                'courses' => array_slice($needed, 0, 20),
                'more_courses' => max(0, count($needed) - 20),
            ];
        }
        foreach ($group['minimum_reductions'] ?? [] as $change) {
            $adjustments[] = [
                'kind' => 'reduction',
                'group' => $name,
                'key' => (string) ($change['key'] ?? ''),
                'published_milli' => self::int($change['published_milli'] ?? null),
                'required_milli' => self::int($change['required_milli'] ?? null),
            ];
        }
        $coverage = is_array($group['coverage'] ?? null) ? $group['coverage'] : null;
        return [
            'group' => [
                'name' => $name,
                'status' => $status,
                'requirement_type' => ($group['requirement_type'] ?? null) === 'courses' ? 'courses' : 'credits',
                'required_credits_milli' => self::int($group['required_credits_milli'] ?? null),
                'required_courses' => self::int($group['required_courses'] ?? null),
                'applied_credits_milli' => $established
                    ? (self::int($coverage['applied_credits_milli'] ?? null) ?? $appliedCredits) : null,
                'applied_courses' => $established
                    ? (self::int($coverage['applied_courses'] ?? null) ?? $appliedCourses) : null,
                'available_credits_milli' => $gaps === null ? null
                    : self::int($gaps['credit_upper_bound_milli'] ?? null),
                'available_courses' => $gaps === null ? null : self::int($gaps['course_upper_bound'] ?? null),
                'minimum_grade_points_milli' => self::int($group['minimum_grade_points_milli'] ?? null),
                'minimum_average_gpa_milli' => self::int($group['minimum_average_gpa_milli'] ?? null),
                'average_gpa' => self::averageGpa($group['average_gpa'] ?? null),
                'credit_limits' => self::creditLimits($group['credit_limits'] ?? null),
                'sequences' => self::sequences($group['sequences'] ?? null),
                'adjusted' => $adjustments !== [],
                'still_needed' => $stillNeeded[0] ?? null,
                'rows' => $rows,
            ],
            'still_needed' => $stillNeeded,
            'adjustments' => $adjustments,
            'records' => $used,
        ];
    }

    /**
     * Pass/fail and transfer credit limits: fixed codes and credit numbers only.
     * @return array<string,mixed>|null
     */
    private static function creditLimits(mixed $limits): ?array
    {
        if ($limits === null) {
            return null;
        }
        try {
            $limits = GroupCreditLimits::explanation($limits);
        } catch (CorruptHistoryException) {
            return null;
        }
        $result = ['status' => $limits['status']];
        foreach (['pass_fail', 'transfer'] as $category) {
            if (isset($limits[$category])) {
                $result[$category] = array_intersect_key(
                    $limits[$category],
                    array_flip(['limit_milli', 'published_milli', 'placed_milli', 'counted_milli', 'eligible_milli']),
                );
            }
        }
        return $result;
    }

    /**
     * Required course sequences: retained course labels and fixed status codes only.
     * @return list<array<string,mixed>>|null
     */
    private static function sequences(mixed $sequences): ?array
    {
        if ($sequences === null) {
            return null;
        }
        try {
            $sequences = GroupCourseSequences::explanations($sequences);
        } catch (CorruptHistoryException) {
            return null;
        }
        return array_map(static fn(array $row): array => array_intersect_key(
            $row,
            array_flip(['first_code', 'first_title', 'then_code', 'then_title', 'same_term', 'status']),
        ), $sequences);
    }

    /**
     * The group's minimum average GPA review: fixed codes and grade-point numbers only.
     * @return array<string,mixed>|null
     */
    private static function averageGpa(mixed $average): ?array
    {
        if (!is_array($average) || !is_string($average['status'] ?? null)) {
            return null;
        }
        return [
            'status' => $average['status'],
            'reason' => is_string($average['reason'] ?? null) ? $average['reason'] : null,
            'required_milli' => self::int($average['required_milli'] ?? null),
            'gpa_milli' => self::int($average['gpa_milli'] ?? null),
            'best_possible_milli' => self::int($average['best_possible_milli'] ?? null),
        ];
    }

    /**
     * Why an attempt does not count here, from its match status and the retained grade-point facts. Grade
     * comparisons stay in the grade points the retained grading publications record; nothing is converted.
     *
     * @param array<string,mixed> $record
     * @param array<string,mixed> $group
     * @return array<string,mixed>
     */
    private static function exclusion(string $status, #[\SensitiveParameter] array $record, array $group): array
    {
        $code = self::EXPLANATIONS[$status] ?? 'needs_review';
        $explanation = ['code' => $code];
        if (!in_array($code, ['grade_below_minimum', 'not_passing', 'waived', 'in_progress'], true)) {
            $explanation['detail'] = $status;
        }
        $grade = is_array($record['retained_grade'] ?? null) ? $record['retained_grade'] : [];
        if (in_array($code, ['grade_below_minimum', 'not_passing'], true) && is_string($grade['code'] ?? null)) {
            $explanation['grade'] = $grade['code'];
        }
        if ($code === 'grade_below_minimum') {
            $floors = [];
            $declared = $group['requirement_grade_floors'] ?? null;
            foreach (is_array($declared) ? $declared : [] as $floor) {
                $points = is_array($floor) ? self::int($floor['minimum_points_milli'] ?? null) : null;
                if ($points !== null) {
                    $floors[] = $points;
                }
            }
            $groupFloor = self::int($group['minimum_grade_points_milli'] ?? null);
            $cardFloor = $floors === [] ? null : min($floors);
            $required = $status === 'insufficient_grade' ? $groupFloor : $cardFloor;
            $earned = self::int($grade['points_milli'] ?? null);
            if ($required !== null && $earned !== null && ($grade['grading_publication_retained'] ?? true) !== false) {
                $explanation['required_points_milli'] = $required;
                $explanation['earned_points_milli'] = $earned;
            }
        }
        return $explanation;
    }

    /**
     * @param array<string,mixed> $record
     * @return array<string,mixed>
     */
    private static function courseRow(#[\SensitiveParameter] array $record, string $status): array
    {
        $pending = ($record['academic_state'] ?? null) === 'awaiting_grade';
        $grade = $record['retained_grade']['code'] ?? null;
        return [
            'course_code' => (string) ($record['course_code'] ?? ''),
            'course_title' => (string) ($record['course_title'] ?? ''),
            'term_code' => ($record['term_label_retained'] ?? false) && is_string($record['term_code'] ?? null)
                ? $record['term_code'] : null,
            'grade' => $pending ? 'IP' : (is_string($grade) ? $grade : null),
            'credits_milli' => $pending
                ? self::int($record['attempted_milli'] ?? null)
                : self::int($record['recorded_earned_milli'] ?? null),
            'transfer' => ($record['credit_type'] ?? null) === 'transfer',
            'status' => $status,
        ];
    }

    private static function int(mixed $value): ?int
    {
        return is_int($value) ? $value : null;
    }

    private static function percent(?int $actual, ?int $required): ?int
    {
        if ($actual === null || $required === null) {
            return null;
        }
        if ($required <= 0) {
            return 100;
        }
        return min(100, intdiv(max(0, $actual) * 100, $required));
    }
}
