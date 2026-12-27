<?php

declare(strict_types=1);

namespace Tests\Unit;

use Domain\DegreeAudit\ValueObject\DegreeAuditReport;
use Infrastructure\Documents\DegreeAuditPdfRenderer;
use PHPUnit\Framework\TestCase;

/**
 * Each readable audit row explains why a course counts, could count or does not count. The explanation
 * comes from the evaluated view alone: fictional records, placements and match statuses only.
 */
final class DegreeAuditExplanationTest extends TestCase
{
    public function testAnEstablishedPlacementExplainsAppliedSharedSurplusAndExcludedCourses(): void
    {
        $report = DegreeAuditReport::fromProgress($this->view('feasible', [
            $this->group('Core', [
                $this->placement(0, 'FIC.101', 3000),
                $this->placement(7, 'FIC.170', 3000, substitution: 'FIC.105'),
            ], [
                $this->target('FIC.102', [[1, 'candidate']]),
                $this->target('FIC.103', [[2, 'candidate']]),
                $this->target('FIC.104', [
                    [3, 'insufficient_grade'],
                    [4, 'scale_differs'],
                    [5, 'completed_before_window'],
                ]),
                $this->target('FIC.106', [], waived: true),
            ], minimumPoints: 2000),
            $this->group('Electives', [$this->placement(1, 'FIC.102', 3000)], []),
        ]));
        self::assertNotNull($report);
        $core = $this->rows($report['groups'][0]);
        self::assertSame(['code' => 'applied', 'credits_milli' => 3000], $core['FIC.101']['explanation']);
        self::assertSame(['code' => 'substituted', 'course' => 'FIC.105'], $core['FIC.170']['explanation']);
        self::assertSame(['code' => 'used_elsewhere', 'group' => 'Electives'], $core['FIC.102']['explanation']);
        self::assertSame('not_needed', $core['FIC.103']['status']);
        self::assertSame(['code' => 'not_needed'], $core['FIC.103']['explanation']);
        self::assertSame([
            'code' => 'grade_below_minimum',
            'grade' => 'D',
            'required_points_milli' => 2000,
            'earned_points_milli' => 1000,
        ], $core['FIC.104/3']['explanation']);
        self::assertSame(['code' => 'needs_review', 'detail' => 'scale_differs'], $core['FIC.104/4']['explanation']);
        self::assertSame(
            ['code' => 'time_rule', 'detail' => 'completed_before_window'],
            $core['FIC.104/5']['explanation'],
        );
        self::assertSame(['code' => 'waived'], $core['FIC.106']['explanation']);
        self::assertNull($report['groups'][0]['still_needed']);

        $unused = array_column($report['unused'], 'explanation', 'term_code');
        self::assertSame(['group' => 'Core', 'code' => 'not_needed'], $unused['25/FA']);
        self::assertSame('grade_below_minimum', $unused['25/SP']['code']);
        self::assertSame('Core', $unused['25/SP']['group']);
        self::assertSame('time_rule', $unused['19/FA']['code']);
        self::assertSame(['code' => 'not_on_any_list'], $unused['22/FA']);
        self::assertArrayNotHasKey('24/SP', $unused, 'A course applied to another group is not unused.');
        self::assertSame(['not_applied'], array_values(array_unique(array_column($report['unused'], 'status'))));
        self::assertStringNotContainsString('reason', json_encode($report, JSON_THROW_ON_ERROR));
    }

    public function testAWorkUsedByTwoGroupsUnderSharingIsListedOnceInEachGroup(): void
    {
        $report = DegreeAuditReport::fromProgress($this->view('feasible', [
            $this->group('Core', [$this->placement(0, 'FIC.101', 3000)], [
                $this->target('FIC.101', [[0, 'candidate']]),
            ]),
            $this->group('Writing', [$this->placement(0, 'FIC.101', 3000)], []),
        ]));
        foreach ($report['groups'] as $group) {
            self::assertCount(1, $group['rows']);
            self::assertSame('applied', $group['rows'][0]['explanation']['code']);
        }
    }

    public function testAnUnsettledReviewExplainsEligibleInProgressNeededAndUnknownRuleFacts(): void
    {
        $group = $this->group('Core', [], [
            $this->target('FIC.101', [[0, 'candidate']]),
            $this->target('FIC.102', [[6, 'in_progress']]),
            $this->target('FIC.103', [], required: true),
        ], gaps: ['has_shortfall' => true, 'credit_shortfall_milli' => 3000, 'course_shortfall' => null,
            'credit_upper_bound_milli' => 3000, 'course_upper_bound' => 1]);
        $group['course_rule_checks'] = [
            ['requirement' => 1, 'record_index' => 1, 'outcome' => 'unknown'],
            ['requirement' => 2, 'record_index' => 1, 'outcome' => 'unknown'],
            ['requirement' => 1, 'record_index' => 2, 'outcome' => 'does_not_match'],
        ];
        $report = DegreeAuditReport::fromProgress($this->view('infeasible', [$group]));
        $rows = $this->rows($report['groups'][0]);
        self::assertSame(['code' => 'eligible'], $rows['FIC.101']['explanation']);
        self::assertSame(['code' => 'in_progress'], $rows['FIC.106']['explanation']);
        self::assertSame(['code' => 'needed'], $rows['FIC.103']['explanation']);
        self::assertSame(['code' => 'needs_review', 'detail' => 'rule_facts_unknown'], $rows['FIC.102']['explanation']);
        self::assertCount(1, array_filter(
            $report['groups'][0]['rows'],
            static fn(array $row): bool => $row['course_code'] === 'FIC.103',
        ), 'A course that does not match a rule is not listed under it.');
        self::assertSame(3000, $report['groups'][0]['still_needed']['credit_shortfall_milli']);
        self::assertSame([], $report['unused'], 'Without an established placement no course is called unused.');
    }

    public function testGradeExplanationsStayInRecordedGradePointsAndNeverConvertScales(): void
    {
        $group = $this->group('Core', [], [
            $this->target('FIC.104', [
                [3, 'requirement_grade_insufficient'],
                [8, 'insufficient_grade'],
                [9, 'not_passing'],
            ]),
        ], minimumPoints: 2000);
        $group['requirement_grade_floors'] = [
            ['requirement' => 1, 'minimum_points_milli' => 2500],
            ['requirement' => 2, 'minimum_points_milli' => 1700],
        ];
        $rows = $this->rows(DegreeAuditReport::fromProgress($this->view('infeasible', [$group]))['groups'][0]);
        self::assertSame(1700, $rows['FIC.104/3']['explanation']['required_points_milli']);
        self::assertSame(
            ['code' => 'grade_below_minimum', 'grade' => 'C'],
            $rows['FIC.104/8']['explanation'],
            'Without a retained grading publication no grade-point comparison is shown.'
        );
        self::assertSame(['code' => 'not_passing', 'grade' => 'F'], $rows['FIC.104/9']['explanation']);
    }

    public function testThePdfShowsEachExplanationInTheStatusCellWithoutExtraColumns(): void
    {
        $report = DegreeAuditReport::fromProgress($this->view('feasible', [
            $this->group('Core', [$this->placement(0, 'FIC.101', 3000)], [
                $this->target('FIC.104', [[3, 'insufficient_grade']]),
            ], minimumPoints: 2000),
        ]));
        $html = new DegreeAuditPdfRenderer()->html([
            'institution' => 'Fictional College',
            'student' => ['name' => 'Fictional Learner', 'institutional_id' => 'FIX-0001'],
            'as_of' => '2026-12-24',
            'reports' => [['label' => null] + $report],
        ]);
        self::assertStringContainsString('Counts toward this group (3 credits).', $html);
        self::assertStringContainsString(
            'Grade D (1 grade points) is below the 2 grade points this requirement needs.',
            $html,
        );
        self::assertStringContainsString('Courses not applied anywhere', $html);
        self::assertStringContainsString('Not on the list for any course group.', $html);
        self::assertStringContainsString('Core: Grade D', $html);
        preg_match_all('/<tr>\s*(?:<th scope="col">[^<]*<\/th>\s*)+<\/tr>/', $html, $headers);
        foreach ($headers[0] as $header) {
            self::assertLessThanOrEqual(6, substr_count($header, '<th'));
        }
    }

    public function testThePdfExplainsCreditLimitsAndRequiredOrderWithoutInternalIdentities(): void
    {
        $group = $this->group('Core', [$this->placement(0, 'FIC.101', 3000)], []);
        $group['credit_limits'] = ['status' => 'surplus_not_counted', 'placed_credits_milli' => 9000,
            'counted_credits_milli' => 6000, 'transfer' => ['limit_milli' => 3000, 'published_milli' => 3000,
                'adjusted' => false, 'eligible_milli' => 6000, 'placed_milli' => 6000, 'counted_milli' => 3000]];
        $group['sequences'] = [['id' => '01J0000000000000000000SEQ1', 'first_code' => 'FIC.101',
            'first_title' => 'Fictional one', 'then_code' => 'FIC.201', 'then_title' => 'Fictional two',
            'same_term' => false, 'status' => 'not_followed']];
        $report = DegreeAuditReport::fromProgress($this->view('feasible', [$group]));
        self::assertArrayNotHasKey('adjusted', $report['groups'][0]['credit_limits']['transfer']);
        self::assertArrayNotHasKey('id', $report['groups'][0]['sequences'][0]);
        $html = new DegreeAuditPdfRenderer()->html([
            'institution' => 'Fictional College',
            'student' => ['name' => 'Fictional Learner', 'institutional_id' => 'FIX-0001'],
            'as_of' => '2026-12-24',
            'reports' => [['label' => null] + $report],
        ]);
        self::assertStringContainsString('At most 3 transfer credits count', $html);
        self::assertStringContainsString('3 of 6 placed here count', $html);
        self::assertStringContainsString('FIC.101 before FIC.201', $html);
        self::assertStringContainsString('not followed', $html);
        self::assertStringNotContainsString('01J0000000000000000000SEQ1', $html);
        // A damaged explanation is left out instead of printed.
        $group['sequences'][0]['status'] = 'skipped';
        self::assertNull(DegreeAuditReport::fromProgress($this->view('feasible', [$group]))['groups'][0]['sequences']);
    }

    public function testARowAppliedToAnotherGroupNamesThatGroupOnceInThePdf(): void
    {
        $report = DegreeAuditReport::fromProgress($this->view('feasible', [
            $this->group('Core', [$this->placement(0, 'FIC.101', 3000)], [
                $this->target('FIC.102', [[1, 'candidate']]),
            ]),
            $this->group('Electives', [$this->placement(1, 'FIC.102', 3000)], []),
        ]));
        self::assertNotNull($report);
        // The explanation code is kept in the data; only the repeated sentence is left out.
        self::assertSame(
            ['code' => 'used_elsewhere', 'group' => 'Electives'],
            $this->rows($report['groups'][0])['FIC.102']['explanation'],
        );
        $html = new DegreeAuditPdfRenderer()->html([
            'institution' => 'Fictional College',
            'student' => ['name' => 'Fictional Learner', 'institutional_id' => 'FIX-0001'],
            'as_of' => '2026-12-24',
            'reports' => [['label' => null] + $report],
        ]);
        self::assertStringContainsString('Applied to Electives', $html);
        self::assertStringNotContainsString('Counts toward Electives instead.', $html);
    }

    /** @return array<string,array<string,mixed>> Rows by course code, or code/record when a course repeats. */
    private function rows(array $group): array
    {
        $rows = [];
        foreach ($group['rows'] as $row) {
            $key = $row['course_code'];
            if (isset($rows[$key]) || in_array($row['course_code'], ['FIC.104'], true)) {
                $key .= '/' . array_search($row['term_code'], array_column($this->records(), 'term_code'), true);
            }
            $rows[$key] = $row;
        }
        return $rows;
    }

    /** @return list<array<string,mixed>> */
    private function records(): array
    {
        $record = static fn(string $code, string $term, ?string $grade, ?int $points, string $state = 'completed',
            bool $retained = true): array => [
            'course_code' => $code,
            'course_title' => 'Fictional ' . $code,
            'term_code' => $term,
            'term_label_retained' => true,
            'academic_state' => $state,
            'placement' => 'not_used',
            'attempted_milli' => 3000,
            'recorded_earned_milli' => $state === 'completed' ? 3000 : null,
            'credit_type' => 'institutional',
            'retained_grade' => $grade === null ? null
                : ['code' => $grade, 'points_milli' => $points, 'grading_publication_retained' => $retained],
        ];
        return [
            $record('FIC.101', '24/FA', 'A', 4000),
            $record('FIC.102', '24/SP', 'B', 3000),
            $record('FIC.103', '25/FA', 'A', 4000),
            $record('FIC.104', '25/SP', 'D', 1000),
            $record('FIC.104', '25/SU', 'C', 2000),
            $record('FIC.104', '19/FA', 'A', 4000),
            $record('FIC.106', '26/FA', null, null, 'awaiting_grade'),
            $record('FIC.170', '23/FA', 'A', 4000),
            $record('FIC.104', '26/SP', 'C', 2000, retained: false),
            $record('FIC.104', '26/SU', 'F', 0),
            $record('FIC.199', '22/FA', 'B', 3000),
        ];
    }

    private function view(string $outcome, array $groups): array
    {
        return [
            'status' => 'review',
            'context' => ['name' => 'Fictional Program', 'academic_year_code' => '2026', 'version' => 1],
            'input_status' => 'complete',
            'records' => $this->records(),
            'minimums' => [],
            'work_summary' => ['awaiting_grade_milli' => 3000],
            'allocation' => ['outcome' => $outcome, 'groups' => $groups],
        ];
    }

    private function group(
        string $name,
        array $placements,
        array $review,
        ?int $minimumPoints = null,
        ?array $gaps = null,
    ): array {
        return [
            'name' => $name,
            'requirement_type' => 'credits',
            'required_credits_milli' => 6000,
            'required_courses' => null,
            'minimum_grade_points_milli' => $minimumPoints,
            'minimum_average_gpa_milli' => null,
            'placements' => $placements,
            'course_review' => $review,
            'gaps' => $gaps,
            'coverage' => null,
        ];
    }

    private function placement(int $record, string $code, int $credits, ?string $substitution = null): array
    {
        return [
            'course_code' => $code,
            'course_title' => 'Fictional ' . $code,
            'credits_milli' => $credits,
            'evidence_options' => [[$record]],
            'via_substitution' => $substitution !== null,
            'via_course_publication_acceptance' => false,
            'target_code' => $substitution,
            'target_title' => $substitution === null ? null : 'Fictional ' . $substitution,
        ];
    }

    /** @param list<array{0:int,1:string}> $attempts */
    private function target(string $code, array $attempts, bool $waived = false, bool $required = false): array
    {
        return [
            'course_code' => $code,
            'course_title' => 'Fictional ' . $code,
            'required' => $required,
            'waived' => $waived,
            'placement' => 'not_used',
            'attempts' => array_map(static fn(array $attempt): array => [
                'record_index' => $attempt[0],
                'status' => $attempt[1],
                'via_substitution' => false,
                'selected' => false,
            ], $attempts),
        ];
    }
}
