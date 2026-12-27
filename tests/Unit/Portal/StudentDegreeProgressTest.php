<?php

declare(strict_types=1);

namespace Tests\Unit\Portal;

use Domain\Portal\ValueObject\StudentDegreeProgress;
use PHPUnit\Framework\TestCase;

final class StudentDegreeProgressTest extends TestCase
{
    public function testJointDepartmentLabelsKeepTheirCollegesWithoutExposingInternalReferences(): void
    {
        $review = $this->combined();
        $department = ['id' => \Domain\Shared\ValueObject\EntityId::generate()->value,
            'code' => 'LING', 'title' => 'Fictional Languages',
            'school' => ['id' => \Domain\Shared\ValueObject\EntityId::generate()->value,
                'code' => 'ARTS', 'title' => 'Fictional Arts college']];
        $review['components'][1]['progress']['context']['specialization']['department'] = null;
        $review['components'][1]['progress']['context']['specialization']['additional_departments'] = [$department];
        $component = new StudentDegreeProgress($review)->describe()['components'][1];
        self::assertSame('Fictional Languages', $component['additional_departments'][0]['title']);
        self::assertSame('Fictional Arts college', $component['additional_departments'][0]['school']['title']);
        self::assertArrayNotHasKey('id', $component['additional_departments'][0]);
        self::assertArrayNotHasKey('id', $component['additional_departments'][0]['school']);
        self::assertArrayNotHasKey('additional_departments', new StudentDegreeProgress($this->combined())
            ->describe()['components'][1]);
    }

    public function testProgramOwnershipIsRedactedAndEarlierUnknownOwnershipIsNotInvented(): void
    {
        $review = $this->review();
        self::assertArrayNotHasKey('program_ownership', new StudentDegreeProgress($review)->describe()['context']);
        $department = ['id' => \Domain\Shared\ValueObject\EntityId::generate()->value,
            'code' => 'LING', 'title' => 'Fictional Languages',
            'school' => ['id' => \Domain\Shared\ValueObject\EntityId::generate()->value,
                'code' => 'ARTS', 'title' => 'Fictional Arts college']];
        $review['context']['program_ownership'] = ['department' => null, 'additional_departments' => [$department]];
        $safe = new StudentDegreeProgress($review)->describe()['context']['program_ownership'];
        self::assertSame('Fictional Arts college', $safe['additional_departments'][0]['school']['title']);
        self::assertArrayNotHasKey('id', $safe['additional_departments'][0]);
        self::assertArrayNotHasKey('id', $safe['additional_departments'][0]['school']);
        $review['context']['program_ownership']['additional_departments'][] = $department;
        $this->expectException(\Domain\Shared\Exception\ValidationException::class);
        new StudentDegreeProgress($review);
    }

    private function review(string $outcome = "feasible"): array
    {
        $secret = "fictional-staff-only-detail";
        return [
            "status" => "review",
            "input_status" => "verified",
            "current_record_count" => 1,
            "actor" => $secret,
            "context" => [
                "name" => "Fictional degree",
                "academic_year_code" => "2026-2027",
                "version" => 1,
                "cohort_changed" => false,
                "requirements_version_id" => $secret,
            ],
            "minimums" => [
                [
                    "key" => "min_overall_gpa_milli",
                    "required_milli" => 3000,
                    "actual_minimum_milli" => null,
                    "actual_maximum_milli" => null,
                    "status" => "unknown",
                    "reason" => $secret,
                ],
            ],
            "gpa" => [
                "cumulative" => [
                    "ready" => true,
                    "milli" => null,
                    "credits_milli" => 0,
                    "quality_points_milli" => 0,
                    "reason" => $secret,
                ],
                "overall" => [
                    "ready" => false,
                    "milli" => null,
                    "credits_milli" => null,
                    "quality_points_milli" => null,
                ],
            ],
            "work_summary" => [
                "placement_established" => $outcome === "feasible",
                "unused_completed_count" => null,
                "awaiting_grade_count" => 1,
                "awaiting_grade_milli" => 3000,
                "reason" => $secret,
            ],
            "policy" => [
                "repeat_credit" => "highest_earned",
                "repeat_gpa" => "all_eligible",
                "transfer_overall_gpa" => "exclude",
                "attempt_order" => "academic_period",
                "private" => $secret,
            ],
            "allocation" => [
                "outcome" => $outcome,
                "groups" => [
                    [
                        "id" => $secret,
                        "name" => "Fictional group",
                        "version_id" => $secret,
                        "rules" => [$secret],
                        "coverage" => [
                            "applied_credits_milli" => 3000, "applied_courses" => 1, "reason" => $secret,
                            "rules" => [$secret => [
                                "mode" => "credits", "applied_credits_milli" => 3000, "applied_courses" => 1,
                                "covered_courses" => 1, "required_courses" => null, "required_credits_milli" => 3000,
                                "waived_courses" => 0, "rule_id" => $secret, "eligibility" => [$secret],
                            ]],
                        ],
                        "placements" => [
                            [
                                "course_id" => $secret,
                                "course_code" => "MATH.101",
                                "course_title" => "Fictional Algebra",
                                "credits_milli" => 3000,
                                "target_code" => "MATH.101",
                                "target_title" => "Algebra",
                                "via_substitution" => false,
                                "work_options" => [[$secret]],
                                "rule_credits_milli" => [$secret => 3000],
                            ],
                        ],
                    ],
                ],
            ],
            "records" => [
                [
                    "id" => $secret,
                    "term_id" => $secret,
                    "course_code" => "MATH.101",
                    "course_title" => "Fictional Algebra",
                    "attempted_milli" => 3000,
                    "term_code" => "26/FA",
                    "term_label_retained" => true,
                    "academic_state" => "awaiting_grade",
                    "placement" => "unplaced",
                    "credit" => "included",
                    "overall_gpa" => "undetermined",
                    "cumulative_gpa" => "excluded",
                    "grade_state" => "retained",
                    "credit_type" => "institutional",
                    "recorded_earned_milli" => 3000,
                    "completed_on" => "2026-12-15",
                    "retained_grade" => [
                        "code" => "A", "points_milli" => 4000, "grading_publication_retained" => true,
                        "id" => $secret, "scale_version_id" => $secret, "reason" => $secret,
                    ],
                    "uses" => [$secret],
                ],
            ],
        ];
    }
    public function testPortalDistinguishesPublicationAcceptanceFromSubstitutionWithoutExposingCourseKeys(): void
    {
        $review = $this->review();
        $placement = &$review['allocation']['groups'][0]['placements'][0];
        $placement['via_substitution'] = true;
        $placement['target_course_id'] = $placement['course_id'];
        $same = new StudentDegreeProgress($review)->describe()['allocation']['groups'][0]['placements'][0];
        self::assertTrue($same['via_course_publication_acceptance']);
        self::assertArrayNotHasKey('course_id', $same);
        self::assertArrayNotHasKey('target_course_id', $same);

        $placement['target_course_id'] = 'fictional-other-course';
        $different = new StudentDegreeProgress($review)->describe()['allocation']['groups'][0]['placements'][0];
        self::assertFalse($different['via_course_publication_acceptance']);
        self::assertTrue($different['via_substitution']);
    }

    public function testPortalSnapshotPreservesUnknownsWithoutLeakingStaffAndSourceReferences(): void
    {
        $view = new StudentDegreeProgress($this->review());
        $data = $view->describe();
        self::assertStringNotContainsString("fictional-staff-only-detail", json_encode($data));
        self::assertStringNotContainsString("rule_credits_milli", json_encode($data));
        self::assertNull($data["minimums"][0]["actual_minimum_milli"]);
        self::assertNull($data["gpa"]["cumulative"]["milli"]);
        self::assertSame(0, $data["gpa"]["cumulative"]["credits_milli"]);
        self::assertSame(
            "Fictional Algebra",
            $data["allocation"]["groups"][0]["placements"][0]["course_title"],
        );
        self::assertStringNotContainsString("Fictional Algebra", print_r($view, true));
        $coverage = $data['allocation']['groups'][0]['coverage'];
        self::assertSame(3000, $coverage['applied_credits_milli']);
        self::assertSame(1, $coverage['applied_courses']);
        self::assertSame([0], array_keys($coverage['rules']));
        self::assertSame([[0]], $data['allocation']['groups'][0]['placements'][0]['evidence_options']);
        self::assertSame(
            ['code' => 'A', 'points_milli' => 4000, 'grading_publication_retained' => true],
            $data['records'][0]['retained_grade'],
        );
        self::assertSame(3000, $data['records'][0]['recorded_earned_milli']);
        self::assertStringNotContainsString('work_options', json_encode($data));
        self::assertSame(3000, $coverage['rules'][0]['required_credits_milli']);
    }
    public function testIncompletePlacementCannotExposeAProposedPartialPlan(): void
    {
        $data = new StudentDegreeProgress($this->review("undetermined"))->describe();
        self::assertSame([], $data["allocation"]["groups"][0]["placements"]);
        self::assertNull($data['allocation']['groups'][0]['coverage']);
    }
    public function testUnsupportedAverageGpaRetainsItsThresholdWithoutClaimingCoverage(): void
    {
        $review = $this->review('unsupported');
        $review['allocation']['groups'][0]['minimum_average_gpa_milli'] = 2750;
        $group = new StudentDegreeProgress($review)->describe()['allocation']['groups'][0];
        self::assertSame(2750, $group['minimum_average_gpa_milli']);
        self::assertSame([], $group['placements']);
        self::assertNull($group['coverage']);
    }
    public function testGroupAverageGpaCopiesOnlyFixedCodesAndNumbersAndRejectsAlteredResults(): void
    {
        $review = $this->review('infeasible');
        $average = [
            'required_milli' => 2500, 'published_milli' => 3000, 'adjusted' => true, 'status' => 'below_minimum',
            'reason' => null, 'gpa_milli' => 2000, 'credits_milli' => 6000, 'quality_points_milli' => 12000,
            'best_possible_milli' => 2000,
        ];
        $review['allocation']['groups'][0]['average_gpa'] = $average;
        $group = new StudentDegreeProgress($review)->describe()['allocation']['groups'][0];
        self::assertSame($average, $group['average_gpa']);
        foreach (
            [
                ['status' => 'met'],
                ['reason' => 'private note'],
                ['adjusted' => false],
                ['gpa_milli' => -1],
                ['work_ids' => ['fictional']],
            ] as $change
        ) {
            $review['allocation']['groups'][0]['average_gpa'] = $change + $average;
            try {
                new StudentDegreeProgress($review);
                self::fail('An altered group average was projected.');
            } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
                self::assertTrue(true);
            }
        }
    }
    public function testGroupCreditLimitsAndSequencesCopyOnlyFixedCodesNumbersAndRetainedCourseLabels(): void
    {
        $review = $this->review('infeasible');
        $limits = ['status' => 'surplus_not_counted', 'placed_credits_milli' => 9000, 'counted_credits_milli' => 6000,
            'pass_fail' => ['limit_milli' => 3000, 'published_milli' => 0, 'adjusted' => true,
                'eligible_milli' => 6000, 'placed_milli' => 6000, 'counted_milli' => 3000]];
        $sequence = ['id' => '01J0000000000000000000SEQ1', 'first_code' => 'FICT.101', 'first_title' => 'Fictional one',
            'then_code' => 'FICT.201', 'then_title' => 'Fictional two', 'same_term' => false,
            'status' => 'not_followed'];
        $review['allocation']['groups'][0]['credit_limits'] = $limits;
        $review['allocation']['groups'][0]['sequences'] = [$sequence];
        $group = new StudentDegreeProgress($review)->describe()['allocation']['groups'][0];
        self::assertSame($limits, $group['credit_limits']);
        unset($sequence['id']);
        self::assertSame([$sequence], $group['sequences']);
        foreach (
            [
                ['credit_limits', ['status' => 'other'] + $limits],
                ['credit_limits', $limits + ['work_ids' => ['fictional']]],
                ['sequences', [['status' => 'skipped'] + $sequence + ['id' => '01J0000000000000000000SEQ1']]],
                ['sequences', [$sequence + ['id' => '01J0000000000000000000SEQ1', 'student' => 'Fictional']]],
            ] as [$key, $change]
        ) {
            $altered = $review;
            $altered['allocation']['groups'][0][$key] = $change;
            try {
                new StudentDegreeProgress($altered);
                self::fail('An altered group rule explanation was projected.');
            } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
                self::assertTrue(true);
            }
        }
    }
    public function testMissingDuplicateAndUnboundedEvidenceReferencesAreRejected(): void
    {
        $cases = [
            [],
            [[]],
            [["foreign-record"]],
            [["fictional-staff-only-detail", "fictional-staff-only-detail"]],
        ];
        foreach ($cases as $options) {
            $review = $this->review();
            $review["allocation"]["groups"][0]["placements"][0]["work_options"] = $options;
            try {
                new StudentDegreeProgress($review);
                self::fail("Invalid evidence was presented as retained coursework.");
            } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
                self::assertTrue(true);
            }
        }
        $review = $this->review();
        $record = $review["records"][0];
        $review["records"] = [];
        $ids = [];
        foreach (range(1, 200) as $i) {
            $ids[] = $id = str_pad((string) $i, 26, "0", STR_PAD_LEFT);
            $review["records"][] = array_replace($record, ["id" => $id]);
        }
        $placement = $review["allocation"]["groups"][0]["placements"][0];
        $placement["work_options"] = [$ids];
        $review["allocation"]["groups"][0]["placements"] = array_fill(0, 101, $placement);
        $this->expectException(\Domain\Shared\EventSourcing\CorruptHistoryException::class);
        new StudentDegreeProgress($review);
    }
    public function testLimitedResultsCannotExposePartialTotalsOrWork(): void
    {
        $review = $this->review();
        $review["status"] = "limited";
        self::assertSame(["status" => "limited"], new StudentDegreeProgress($review)->describe());
    }

    private function namedReview(string $outcome = 'feasible'): array
    {
        $review = $this->review($outcome);
        $review['allocation']['groups'][0]['course_review'] = [
            [
                'course_id' => 'fictional-private-course',
                'course_code' => 'MATH.101',
                'course_title' => 'Retained requirement',
                'required' => true,
                'waived' => false,
                'placement' => $outcome === 'feasible' ? 'proposed' : 'not_established',
                'reason' => 'fictional-staff-only-detail',
                'attempts' => [
                    [
                        'work_id' => 'fictional-staff-only-detail',
                        'status' => 'candidate',
                        'selected' => $outcome === 'feasible' ? true : null,
                        'via_substitution' => true,
                        'actor' => 'fictional-staff-only-detail',
                    ],
                ],
            ],
        ];
        return $review;
    }

    public function testCourseDiscoveryIsExplicitPublicNavigationOnlyForMissingUnwaivedNamedWork(): void
    {
        $review = $this->namedReview('infeasible');
        $id = \Domain\Shared\ValueObject\EntityId::generate()->value;
        $row = &$review['allocation']['groups'][0]['course_review'][0];
        $row['course_id'] = $id;
        $row['attempts'] = [];
        $ordinary = new StudentDegreeProgress($review)->describe()['allocation']['groups'][0]['course_review'][0];
        self::assertArrayNotHasKey('catalog_url', $ordinary);
        $safe = new StudentDegreeProgress($review, courseDiscovery: true)->describe();
        self::assertSame(
            '/portal/courses/?course=' . $id,
            $safe['allocation']['groups'][0]['course_review'][0]['catalog_url'],
        );
        self::assertStringNotContainsString('fictional-staff-only-detail', json_encode($safe));
        $row['waived'] = true;
        self::assertArrayNotHasKey('catalog_url', new StudentDegreeProgress($review, courseDiscovery: true)
            ->describe()['allocation']['groups'][0]['course_review'][0]);
    }

    public function testGradePlanningRequiresConclusiveGradesAndAnIncompletePlan(): void
    {
        foreach (['infeasible', 'needs_review', 'undetermined'] as $outcome) {
            $review = $this->namedReview($outcome);
            $row = &$review['allocation']['groups'][0]['course_review'][0];
            $row['course_id'] = \Domain\Shared\ValueObject\EntityId::generate()->value;
            foreach (\Domain\DegreeAudit\ValueObject\CourseMatchStatus::cases() as $status) {
                $row['attempts'][0]['status'] = $status->value;
                $data = new StudentDegreeProgress($review, courseDiscovery: true)->describe();
                self::assertSame(
                    $outcome === 'infeasible' && in_array(
                        $status->value,
                        ['requirement_grade_insufficient', 'insufficient_grade', 'not_passing'],
                        true,
                    ),
                    isset($data['allocation']['groups'][0]['course_review'][0]['catalog_url']),
                    $outcome . ' ' . $status->value,
                );
            }
            unset($row);
        }
    }

    public function testNamedCourseEvidenceIsResponseLocalAndSurvivesAnIncompletePlanWithoutAppliedClaims(): void
    {
        foreach (['feasible', 'infeasible', 'undetermined', 'needs_review'] as $outcome) {
            $data = new StudentDegreeProgress($this->namedReview($outcome))->describe();
            $row = $data['allocation']['groups'][0]['course_review'][0];
            self::assertSame(0, $row['attempts'][0]['record_index']);
            self::assertSame($outcome === 'feasible' ? true : null, $row['attempts'][0]['selected']);
            self::assertSame($outcome === 'feasible' ? 'proposed' : 'not_established', $row['placement']);
            self::assertTrue($row['attempts'][0]['via_substitution']);
            $json = json_encode($data, JSON_THROW_ON_ERROR);
            $privateFields = [
                'fictional-staff-only-detail', 'fictional-private-course', 'work_id', 'course_id', 'actor',
            ];
            foreach ($privateFields as $secret) {
                self::assertStringNotContainsString($secret, $json);
            }
        }
    }

    public function testNamedEvidenceRejectsForeignDuplicateAndPartialPlacementReferences(): void
    {
        $cases = [];
        $base = $this->namedReview()['allocation']['groups'][0]['course_review'][0];
        $bad = $base;
        $bad['attempts'][0]['work_id'] = 'another-student';
        $cases[] = [$bad];
        $bad = $base;
        $bad['attempts'][] = $bad['attempts'][0];
        $cases[] = [$bad];
        $bad = $base;
        $bad['attempts'][0]['status'] = 'in_progress';
        $cases[] = [$bad];
        $cases[] = [$base, $base];
        $cases[] = array_fill(0, 201, $base);
        foreach ($cases as $rows) {
            $review = $this->review();
            $review['allocation']['groups'][0]['course_review'] = $rows;
            try {
                new StudentDegreeProgress($review);
                self::fail('Invalid named evidence was exposed.');
            } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
                self::assertTrue(true);
            }
        }
        $review = $this->namedReview('infeasible');
        $review['allocation']['groups'][0]['course_review'][0]['attempts'][0]['selected'] = true;
        $this->expectException(\Domain\Shared\EventSourcing\CorruptHistoryException::class);
        new StudentDegreeProgress($review);
    }
    private function combined(): array
    {
        $part = $this->review("infeasible");
        $specialization = $part;
        $specialization["context"]["specialization"] = ["code" => "DATA", "title" => "Data science"];
        return [
            "status" => "review",
            "outcome" => "infeasible",
            "sharing" => "one_component",
            "current_record_count" => 1,
            "components" => [
                ["kind" => "degree", "progress" => $part],
                ["kind" => "specialization", "progress" => $specialization],
            ],
            "competition" => [
                "more_conflicts" => false,
                "conflicts" => [
                    [
                        "groups" => [
                            ["component" => 0, "group" => 0, "secret" => "fictional-staff-only-detail"],
                            ["component" => 1, "group" => 0],
                        ],
                        "required_credits_milli" => 6000,
                        "credit_upper_bound_milli" => 3000,
                        "credit_shortfall_milli" => 3000,
                        "required_courses" => 2,
                        "course_upper_bound" => 1,
                        "course_shortfall" => 1,
                        "raw_alias" => "fictional-staff-only-detail",
                    ],
                ],
            ],
        ];
    }
    public function testCombinedShortagesExposeOnlyCapturedPositionsAndValidatedNumericBounds(): void
    {
        $result = new StudentDegreeProgress($this->combined())->describe();
        self::assertSame(
            [["component" => 0, "group" => 0], ["component" => 1, "group" => 0]],
            $result["competition"]["conflicts"][0]["groups"],
        );
        self::assertSame(3000, $result["competition"]["conflicts"][0]["credit_shortfall_milli"]);
        self::assertStringNotContainsString("fictional-staff-only-detail", json_encode($result, JSON_THROW_ON_ERROR));
    }
    public function testCombinedShortagesRejectForeignDuplicateOrInconsistentReferences(): void
    {
        foreach (range(0, 5) as $case) {
            $r = $this->combined();
            if ($case === 0) {
                $r["competition"]["conflicts"][0]["groups"][0]["component"] = 99;
            }
            if ($case === 1) {
                $r["competition"]["conflicts"][0]["groups"][0]["group"] = -1;
            }
            if ($case === 2) {
                $r["competition"]["conflicts"][0]["groups"][1] = $r["competition"]["conflicts"][0]["groups"][0];
            }
            if ($case === 3) {
                $r["competition"]["conflicts"][0]["credit_shortfall_milli"] = 0;
            }
            if ($case === 4) {
                $r["competition"]["conflicts"][0]["required_courses"] = "2";
            }
            if ($case === 5) {
                $r["outcome"] = "feasible";
            }
            try {
                new StudentDegreeProgress($r);
                self::fail("Invalid combined shortage was returned.");
            } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
                self::assertTrue(true);
            }
        }
    }
    public function testCombinedExplanationLimitIsCuratedWithoutInventingEarlierCoverage(): void
    {
        $review = $this->combined();
        self::assertArrayNotHasKey("analysis_limited", new StudentDegreeProgress($review)->describe()["competition"]);
        $review["competition"] = ["conflicts" => [], "more_conflicts" => false, "analysis_limited" => true];
        self::assertSame($review["competition"], new StudentDegreeProgress($review)->describe()["competition"]);
        $review["competition"]["staff_notes"] = "fictional-private-search-detail";
        self::assertStringNotContainsString(
            "fictional-private-search-detail",
            json_encode(new StudentDegreeProgress($review)->describe(), JSON_THROW_ON_ERROR),
        );
    }
    public function testCombinedExplanationLimitRejectsInvalidFlagsAndClaimsOutsideInfeasibility(): void
    {
        foreach (["true", 1, null, [], false] as $flag) {
            $review = $this->combined();
            $review["competition"]["analysis_limited"] = $flag;
            if ($flag === false) {
                $review["outcome"] = "feasible";
                $review["competition"] = ["conflicts" => [], "more_conflicts" => false, "analysis_limited" => true];
            }
            try {
                new StudentDegreeProgress($review);
                self::fail("Invalid explanation coverage was accepted.");
            } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
                self::assertTrue(true);
            }
        }
    }

    private function groupSupport(string $outcome = "infeasible"): array
    {
        $r = $this->review($outcome);
        $group = &$r["allocation"]["groups"][0];
        $group["required_credits_milli"] = 6000;
        $group["required_courses"] = 2;
        $group["rules"] = [];
        $group["gaps"] = [
            "has_shortfall" => true,
            "credit_upper_bound_milli" => 1500,
            "credit_shortfall_milli" => 4500,
            "course_upper_bound" => 1,
            "course_shortfall" => 1,
            "eligible_target_ids" => ["fictional-staff-only-detail"],
            "rules" => [],
        ];
        foreach (["all", "choose", "credits", "pool"] as $i => $mode) {
            $id = str_pad((string) ($i + 10), 26, "0", STR_PAD_LEFT);
            $rule = ["id" => $id, "mode" => $mode, "course_ids" => ["fictional-staff-only-detail"]];
            if ($mode === "credits") {
                $rule["eligibility"] = ["predicate" => "fictional-staff-only-detail"];
            }
            $group["rules"][] = $rule;
            $required = $mode === "all" ? 2 : ($mode === "choose" ? 3 : 0);
            $gap = [
                "id" => $id,
                "required_courses" => $required,
                "course_upper_bound" => 1,
                "shortfall_courses" => max(0, $required - 1),
                "eligible_target_count" => 3,
                "eligible_course_ids" => ["fictional-staff-only-detail", "another-private-identity"],
            ];
            if ($mode === "credits") {
                $gap += [
                    "required_credits_milli" => 6000,
                    "credit_upper_bound_milli" => 1500,
                    "credit_shortfall_milli" => 4500,
                ];
            }
            $group["gaps"]["rules"][] = $gap;
        }
        return $r;
    }
    public function testGroupSupportReturnsNumericBoundsInRetainedOrderWithoutPrivateRuleInputs(): void
    {
        $r = $this->groupSupport();
        $r["allocation"]["groups"][0]["gaps"]["rules"] = array_reverse($r["allocation"]["groups"][0]["gaps"]["rules"]);
        $result = new StudentDegreeProgress($r)->describe();
        $gaps = $result["allocation"]["groups"][0]["gaps"];
        self::assertTrue($gaps["has_shortfall"]);
        self::assertSame(4500, $gaps["credit_shortfall_milli"]);
        self::assertSame(1, $gaps["course_shortfall"]);
        self::assertSame(["all", "choose", "credits", "pool"], array_column($gaps["rules"], "mode"));
        self::assertSame([3, 3, 2, 3], array_column($gaps["rules"], "eligible_count"));
        self::assertSame(4500, $gaps["rules"][2]["credit_shortfall_milli"]);
        self::assertSame([], $result["allocation"]["groups"][0]["placements"]);
        $encoded = json_encode($result, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString("fictional-staff-only-detail", $encoded);
        self::assertStringNotContainsString("another-private-identity", $encoded);
        self::assertStringNotContainsString($r["allocation"]["groups"][0]["rules"][0]["id"], $encoded);
        self::assertArrayNotHasKey("course_ids", $gaps["rules"][0]);
        self::assertArrayNotHasKey("eligibility", $gaps["rules"][2]);
    }
    public function testUnavailableGroupInputsRemainUnknownRatherThanBecomingZeroShortages(): void
    {
        foreach (["needs_review", "unsupported", "undetermined"] as $outcome) {
            $result = new StudentDegreeProgress($this->groupSupport($outcome))->describe();
            self::assertNull($result["allocation"]["groups"][0]["gaps"]);
        }
        $r = $this->groupSupport();
        $r["allocation"]["groups"][0]["gaps"] = null;
        self::assertNull(new StudentDegreeProgress($r)->describe()["allocation"]["groups"][0]["gaps"]);
    }
    public function testGroupSupportRejectsMismatchedCardsAndInconsistentShortages(): void
    {
        foreach (range(0, 9) as $case) {
            $r = $this->groupSupport();
            $gap = &$r["allocation"]["groups"][0]["gaps"];
            if ($case === 0) {
                $gap["credit_shortfall_milli"] = 0;
            }
            if ($case === 1) {
                $gap["course_upper_bound"] = "1";
            }
            if ($case === 2) {
                $gap["rules"][0]["id"] = "foreign-private-rule";
            }
            if ($case === 3) {
                $gap["rules"][1]["id"] = $gap["rules"][0]["id"];
            }
            if ($case === 4) {
                $gap["rules"][2]["credit_shortfall_milli"] = -1;
            }
            if ($case === 5) {
                $gap["rules"][1]["shortfall_courses"] = 0;
            }
            if ($case === 6) {
                $gap["has_shortfall"] = false;
            }
            if ($case === 7) {
                array_pop($gap["rules"]);
            }
            if ($case === 8) {
                $gap["rules"][0]["eligible_target_count"] = 0;
            }
            if ($case === 9) {
                $r["allocation"]["outcome"] = "feasible";
            }
            try {
                new StudentDegreeProgress($r);
                self::fail("Inconsistent shortage data was exposed.");
            } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
                self::assertTrue(true);
            }
            unset($gap);
        }
    }


    public function testCalculationIssuesExposeOnlyKnownScopesAndCodes(): void
    {
        $review = $this->review();
        $review['issues'] = [
            ['component' => 'overall', 'code' => 'chronology_unknown',
                'work_ids' => ['private-id'], 'reason' => 'private-reason', 'actor' => 'private-actor'],
            ['component' => 'credits', 'code' => 'policy_unknown'],
        ];
        $data = new StudentDegreeProgress($review)->describe();
        self::assertSame([
            ['component' => 'overall', 'code' => 'chronology_unknown'],
            ['component' => 'credits', 'code' => 'policy_unknown'],
        ], $data['issues']);
        self::assertStringNotContainsString('private-', json_encode($data));
        self::assertFalse($data['gpa']['overall']['ready']);
    }

    public function testInvalidOrUnboundedCalculationIssuesAreRejected(): void
    {
        $cases = [
            [['component' => 'overall', 'code' => 'private-message']],
            [['component' => 'private-scope', 'code' => 'grade_unknown']],
            array_fill(0, 25, ['component' => 'overall', 'code' => 'grade_unknown']),
            ['not-a-list' => ['component' => 'overall', 'code' => 'grade_unknown']],
            ['private-message'],
        ];
        foreach ($cases as $issues) {
            $review = $this->review();
            $review['issues'] = $issues;
            try {
                new StudentDegreeProgress($review);
                self::fail('Invalid calculation issues were exposed.');
            } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
                self::assertTrue(true);
            }
        }
    }

    public function testGroupReductionsDiscloseOnlyThePublishedAndRequiredAmounts(): void
    {
        $review = $this->review();
        $change = ['key' => 'min_courses', 'published_milli' => 2000, 'required_milli' => 1000];
        $review['allocation']['groups'][0]['minimum_reductions'] = [$change + ['reason' => 'private']];
        $public = new StudentDegreeProgress($review)->describe();
        self::assertSame([$change], $public['allocation']['groups'][0]['minimum_reductions']);
        $review['allocation']['groups'][0]['minimum_reductions'][0]['key'] = 'private';
        $this->expectException(\Domain\Shared\EventSourcing\CorruptHistoryException::class);
        new StudentDegreeProgress($review);
    }

    public function testCardGradeFloorsExposePublicOrdinalsAndValidateRetainedValues(): void
    {
        $review = $this->review("needs_review");
        $review["allocation"]["groups"][0]["rules"] = [
            ["id" => "fictional-private-card", "min_course_grade_points_milli" => 2675],
            ["min_course_grade_points_milli" => null],
            ["min_course_grade_points_milli" => 0],
            ["mode" => "pool"],
        ];
        $public = new StudentDegreeProgress($review)->describe();
        self::assertSame(
            [
                ["requirement" => 1, "minimum_points_milli" => 2675],
                ["requirement" => 2, "minimum_points_milli" => null],
                ["requirement" => 3, "minimum_points_milli" => 0],
            ],
            $public["allocation"]["groups"][0]["requirement_grade_floors"],
        );
        self::assertStringNotContainsString(
            "fictional-private-card",
            json_encode($public, JSON_THROW_ON_ERROR),
        );
        $review["allocation"]["groups"][0]["rules"][0]["min_course_grade_points_milli"] = "2675";
        $this->expectException(\Domain\Shared\EventSourcing\CorruptHistoryException::class);
        new StudentDegreeProgress($review);
    }

    public function testCardOriginsExposeOnlyPublicOrdinalsAndRejectUnsupportedValues(): void
    {
        $review = $this->review("needs_review");
        $review["allocation"]["groups"][0]["rules"] = [
            ["credit_origin" => "institutional", "private" => "fictional-private-note"],
        ];
        $public = new StudentDegreeProgress($review)->describe();
        self::assertSame(
            [["requirement" => 1, "credit_origin" => "institutional"]],
            $public["allocation"]["groups"][0]["requirement_origins"],
        );
        self::assertStringNotContainsString(
            "fictional-private-note",
            json_encode($public, JSON_THROW_ON_ERROR),
        );
        $review["allocation"]["groups"][0]["rules"][0]["credit_origin"] = "staff_override";
        $this->expectException(\Domain\Shared\EventSourcing\CorruptHistoryException::class);
        new StudentDegreeProgress($review);
    }

    public function testGroupEligibilityKeepsOnlyPublicPolicyFactsAndCuratedMissingEvidenceCodes(): void
    {
        $review = $this->review("needs_review");
        $policy = [
            "credit_origin" => "institutional",
            "completed_from" => "2020-01-01",
            "completed_through" => null,
        ];
        $review["allocation"]["groups"][0]["work_eligibility"] = $policy + [
            "reason" => "fictional-private-detail",
        ];
        $review["allocation"]["issues"] = ["completion_date_unknown", "fictional-private-detail"];
        $data = new StudentDegreeProgress($review)->describe();
        self::assertSame($policy, $data["allocation"]["groups"][0]["work_eligibility"]);
        self::assertSame(["completion_date_unknown"], $data["allocation"]["eligibility_issues"]);
        self::assertStringNotContainsString(
            "fictional-private-detail",
            json_encode($data, JSON_THROW_ON_ERROR),
        );
    }
    public function testReviewDateContextMustMatchThePolicyAndContainsOnlyTwoDates(): void
    {
        $review = $this->review("needs_review");
        $policy = array_replace(\Domain\DegreeAudit\ValueObject\GroupWorkEligibility::DEFAULT, [
            "max_age_months_at_evaluation" => 12,
        ]);
        $review["allocation"]["groups"][0]["work_eligibility"] = $policy;
        $context = ["evaluated_on" => "2026-08-10", "earliest_completion_on" => "2025-08-10"];
        $review["allocation"]["groups"][0]["work_evaluation_context"] = $context;
        $review["allocation"]["issues"] = ["evaluation_date_unknown", "private-detail"];
        $data = new StudentDegreeProgress($review)->describe();
        self::assertSame($context, $data["allocation"]["groups"][0]["work_evaluation_context"]);
        self::assertSame(["evaluation_date_unknown"], $data["allocation"]["eligibility_issues"]);
        foreach (
            [
                [],
                $context + ["private" => "detail"],
                array_replace($context, ["earliest_completion_on" => "2025-08-09"]),
                array_replace($context, ["evaluated_on" => "2026-02-30"]),
            ] as $invalid
        ) {
            $review["allocation"]["groups"][0]["work_evaluation_context"] = $invalid;
            try {
                new StudentDegreeProgress($review);
                self::fail("Unverified review-date context accepted.");
            } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
                self::assertTrue(true);
            }
        }
    }

    public function testSendingInstitutionLabelsArePublicButPrivateIdsAreRemoved(): void
    {
        $review = $this->review("needs_review");
        $id = str_repeat("0", 25) . "9";
        $review["allocation"]["groups"][0]["work_eligibility"] = array_replace(
            \Domain\DegreeAudit\ValueObject\GroupWorkEligibility::DEFAULT,
            [
                "transfer_institutions" => [
                    ["id" => $id, "code" => "EXT", "name" => "Fictional college"],
                ],
            ],
        );
        $review["allocation"]["issues"] = ["transfer_institution_unknown"];
        $data = new StudentDegreeProgress($review)->describe();
        self::assertSame(
            [["code" => "EXT", "name" => "Fictional college"]],
            $data["allocation"]["groups"][0]["work_eligibility"]["transfer_institutions"],
        );
        self::assertSame(
            ["transfer_institution_unknown"],
            $data["allocation"]["eligibility_issues"],
        );
        self::assertStringNotContainsString($id, json_encode($data, JSON_THROW_ON_ERROR));
    }

    public function testRecencyContextIsMinimizedAndUnknownPursuitStartIsExplicit(): void
    {
        $review = $this->review("needs_review");
        $review["allocation"]["issues"] = ["pursuit_start_unknown", "fictional-private-detail"];
        $review["allocation"]["groups"][0]["work_eligibility"] = array_replace(
            \Domain\DegreeAudit\ValueObject\GroupWorkEligibility::DEFAULT,
            ["max_age_months_at_pursuit_start" => 60],
        );
        $review["allocation"]["groups"][0]["work_eligibility_context"] = [
            "pursuit_started_on" => null,
            "earliest_completion_on" => null,
        ];
        $owner = new StudentDegreeProgress($review)->describe();
        self::assertSame(["pursuit_start_unknown"], $owner["allocation"]["eligibility_issues"]);
        self::assertNull(
            $owner["allocation"]["groups"][0]["work_eligibility_context"]["pursuit_started_on"],
        );
        self::assertStringNotContainsString("fictional-private-detail", json_encode($owner));
    }
    public function testRecencyContextMustAgreeWithTheRetainedRuleAndCannotCarryPrivateFields(): void
    {
        foreach (
            [
                ["pursuit_started_on" => "2026-08-10", "earliest_completion_on" => "2000-01-01"],
                [
                    "pursuit_started_on" => "2026-08-10",
                    "earliest_completion_on" => "2021-08-10",
                    "private" => "secret",
                ],
            ] as $context
        ) {
            $review = $this->review();
            $review["allocation"]["groups"][0]["work_eligibility"] = array_replace(
                \Domain\DegreeAudit\ValueObject\GroupWorkEligibility::DEFAULT,
                ["max_age_months_at_pursuit_start" => 60],
            );
            $review["allocation"]["groups"][0]["work_eligibility_context"] = $context;
            try {
                new StudentDegreeProgress($review)->describe();
                self::fail("Invalid recency context reached the owner view.");
            } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
                self::assertTrue(true);
            }
        }
    }
}
