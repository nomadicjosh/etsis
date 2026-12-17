<?php

declare(strict_types=1);

namespace Tests\Unit\DegreeAudit;

use Domain\DegreeAudit\Service\CourseMatchEvaluator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CourseMatchEvaluatorTest extends TestCase
{
    public function testPursuitCompletionGateAppliesToBothOriginsAndReturnsTheRetainedBoundary(): void
    {
        [$work, $requirements, $effective] = $this->inputs();
        $requirements['group_details'][self::id(4)]['definition']['work_eligibility'] = array_replace(
            \Domain\DegreeAudit\ValueObject\GroupWorkEligibility::DEFAULT,
            ['completed_since_pursuit_start' => true]
        );
        $effective['pursuit_started_on'] = '2026-01-31';
        foreach (['institutional', 'transfer'] as $origin) {
            $work['credit_type'] = $origin;
            $work['completed_on'] = '2026-01-30';
            self::assertSame(
                'completed_before_pursuit_start',
                $this->first($work, $requirements, $effective)['status']
            );
            $work['completed_on'] = '2026-01-31';
            $match = $this->first($work, $requirements, $effective);
            self::assertSame('candidate', $match['status']);
            self::assertSame('2026-01-31', $match['work_eligibility_context']['earliest_completion_on']);
        }
        unset($effective['pursuit_started_on']);
        self::assertSame('pursuit_start_unknown', $this->first($work, $requirements, $effective)['status']);
    }

    public function testNamedCardChecksExplainSeparateOriginsAndGradeFloorsForAnApprovedAlternative(): void
    {
        [$work, $requirements, $effective] = $this->inputs();
        $target = $work['course_id'];
        $requirements['group_details'][self::id(4)]['definition']['rules'] = [
            ['mode' => 'all', 'course_ids' => [$target], 'credit_origin' => 'transfer'],
            ['mode' => 'choose', 'course_ids' => [$target], 'min_course_grade_points_milli' => 3000],
            ['mode' => 'pool', 'course_ids' => [$target], 'credit_origin' => 'institutional'],
        ];
        $effective['substitutions'][$target] = ['course_id' => self::id(8), 'version_id' => self::id(9)];
        $work['course_id'] = self::id(8);
        $work['course_version_id'] = self::id(9);
        $match = $this->first($work, $requirements, $effective);
        self::assertTrue($match['via_substitution']);
        self::assertSame('candidate', $match['status']);
        self::assertSame([1, 2, 3], array_column($match['named_card_checks'], 'requirement'));
        self::assertSame(
            ['requirement_origin_excluded', 'requirement_grade_insufficient', 'candidate'],
            array_column($match['named_card_checks'], 'status'),
        );
        $rules = &$requirements['group_details'][self::id(4)]['definition']['rules'];
        $rules = [...$rules, ...array_fill(0, 8, $rules[2])];
        $bounded = $this->first($work, $requirements, $effective);
        self::assertCount(10, $bounded['named_card_checks']);
        self::assertTrue($bounded['more_named_card_checks']);
    }

    private static function id(int $n): string
    {
        return str_pad((string) $n, 26, "0", STR_PAD_LEFT);
    }

    private function inputs(): array
    {
        $course = self::id(1);
        $version = self::id(2);
        $scale = self::id(3);
        $group = self::id(4);
        $grade = [
            "points_milli" => 2800,
            "passes" => true,
            "counts_gpa" => true,
            "scale_version_id" => $scale,
        ];
        $work = [
            "id" => self::id(5),
            "course_id" => $course,
            "course_version_id" => $version,
            "status" => "A",
            'credit_type' => 'institutional',
            "grade_recorded" => true,
            "grade" => $grade,
            "attempted_milli" => 3000,
            "completed_milli" => 3000,
            "quality_points_milli" => 8400,
        ];
        $requirements = [
            "grade_scale" => ["version_id" => $scale, "maximum_milli" => 5000],
            "definition" => ["policies" => ["group_reuse" => "one_group"]],
            "group_details" => [
                $group => [
                    "version_id" => self::id(6),
                    "definition" => [
                        "name" => "General education",
                        "min_course_grade_points_milli" => 2700,
                        "courses" => [["course_id" => $course, "version_id" => $version]],
                        "rules" => [["mode" => "all", "course_ids" => [$course]]],
                    ],
                    "course_details" => [$course => ["code" => "MATH.101", "title" => "Retained algebra"]],
                ],
            ],
        ];
        $effective = [
            "groups" => [],
            "waived_course_ids" => [],
            "substitutions" => [],
            "substitution_conflicts" => [],
        ];
        return [$work, $requirements, $effective];
    }

    private function first(array $work, array $requirements, array $effective): array
    {
        return new CourseMatchEvaluator()->page(
            [$work],
            $requirements,
            $effective,
        )[0]["requirement_matches"][0];
    }

    public function testSendingInstitutionUsesRetainedEvidenceAndPreservesKnownAcademicFailures(): void
    {
        [$work, $r, $e] = $this->inputs();
        $r["group_details"][self::id(4)]["definition"]["work_eligibility"] = array_replace(
            \Domain\DegreeAudit\ValueObject\GroupWorkEligibility::DEFAULT,
            [
                "transfer_institutions" => [
                    ["id" => self::id(90), "code" => "EXT", "name" => "Fictional college"],
                ],
            ],
        );
        $work["credit_type"] = "transfer";
        self::assertSame("transfer_institution_unknown", $this->first($work, $r, $e)["status"]);
        $work["grade"]["points_milli"] = 2000;
        self::assertSame("insufficient_grade", $this->first($work, $r, $e)["status"]);
        $work["grade"]["points_milli"] = 2800;
        $work["transfer_institution_id"] = self::id(90);
        self::assertSame("candidate", $this->first($work, $r, $e)["status"]);
        $work["transfer_institution_id"] = self::id(91);
        $outside = $this->first($work, $r, $e);
        self::assertSame("transfer_institution_excluded", $outside["status"]);
        self::assertStringContainsString("recorded sending institution", $outside["explanation"]);
        unset($work['transfer_institution_id']);
        $r['group_details'][self::id(4)]['definition']['rules'][0]['min_course_grade_points_milli'] = 1000;
        $internal = $this->first($work + ['transfer_source' => 'same_institution'], $r, $e);
        self::assertSame("transfer_institution_excluded", $internal['status']);
        self::assertStringContainsString('between programs here', $internal['explanation']);
        self::assertSame($internal['explanation'], $internal['named_card_checks'][0]['explanation']);
        $work["credit_type"] = "institutional";
        self::assertSame("candidate", $this->first($work, $r, $e)["status"]);
    }

    public function testCardGradeFloorUsesRetainedPointsAndTheGroupFloorStillApplies(): void
    {
        [$work, $r, $e] = $this->inputs();
        $g = self::id(4);
        $r["group_details"][$g]["definition"]["min_course_grade_points_milli"] = null;
        $r["group_details"][$g]["definition"]["rules"][0]["min_course_grade_points_milli"] = 2675;
        $work["grade"]["points_milli"] = 2675;
        self::assertSame("candidate", $this->first($work, $r, $e)["status"]);
        $work["grade"]["points_milli"] = 2674;
        $work["quality_points_milli"] = 999999;
        self::assertSame("requirement_grade_insufficient", $this->first($work, $r, $e)["status"]);
        $r["group_details"][$g]["definition"]["rules"][] = [
            "mode" => "pool",
            "course_ids" => [$work["course_id"]],
        ];
        self::assertSame("candidate", $this->first($work, $r, $e)["status"]);
        $r["group_details"][$g]["definition"]["min_course_grade_points_milli"] = 3000;
        self::assertSame("insufficient_grade", $this->first($work, $r, $e)["status"]);
    }

    public function testNamedCardOriginIsAnHonestGroupUnionAndUnknownOriginIsNotInferred(): void
    {
        [$work, $r, $e] = $this->inputs();
        unset($work['credit_type']);
        $group = self::id(4);
        $r["group_details"][$group]["definition"]["rules"][0]["credit_origin"] = "institutional";
        self::assertSame("origin_unknown", $this->first($work, $r, $e)["status"]);
        $work["credit_type"] = "transfer";
        self::assertSame("requirement_origin_excluded", $this->first($work, $r, $e)["status"]);
        $work["credit_type"] = "institutional";
        self::assertSame("candidate", $this->first($work, $r, $e)["status"]);
        $r["group_details"][self::id(4)]["definition"]["rules"][] = [
            "id" => self::id(700),
            "mode" => "pool",
            "minimum_courses" => 0,
            "course_ids" => [$work["course_id"]],
            "credit_origin" => "transfer",
        ];
        $work["credit_type"] = "transfer";
        self::assertSame("candidate", $this->first($work, $r, $e)["status"]);
    }

    public function testInstitutionalPointsUseTheRetainedScaleAndNotWeightedQualityPoints(): void
    {
        [$work, $requirements, $effective] = $this->inputs();
        self::assertSame("candidate", $this->first($work, $requirements, $effective)["status"]);
        $work["grade"]["points_milli"] = 2600;
        $work["quality_points_milli"] = 999999;
        self::assertSame("insufficient_grade", $this->first($work, $requirements, $effective)["status"]);
        $effective["groups"][self::id(4)]["min_course_grade_points_milli"] = 2500;
        self::assertSame("candidate", $this->first($work, $requirements, $effective)["status"]);
    }

    public function testPlacementPreferenceExplainsRestrictionButCannotOverrideTheChosenGroupsEligibility(): void
    {
        [$work, $r, $e] = $this->inputs();
        $e["placements"][$work["course_id"]] = ["group_id" => self::id(99)];
        self::assertSame("placement_restricted", $this->first($work, $r, $e)["status"]);
        $e["placements"][$work["course_id"]]["group_id"] = self::id(4);
        self::assertSame("candidate", $this->first($work, $r, $e)["status"]);
        $work["grade"]["points_milli"] = 2000;
        self::assertSame("insufficient_grade", $this->first($work, $r, $e)["status"]);
        $work["course_version_id"] = self::id(77);
        self::assertSame("course_version_differs", $this->first($work, $r, $e)["status"]);
    }
    public static function states(): array
    {
        return [
            "voided" => [["status" => "V", "grade" => null], "voided"],
            "late drop" => [["status" => "W", "grade" => null], "dropped"],
            "removed early drop" => [["status" => "D"], "dropped"],
            "ungraded" => [
                ["grade_recorded" => false, "completed_milli" => 0, "grade" => null, 'quality_points_milli' => 0],
                "in_progress",
            ],
            "unknown prior grade" => [["grade" => null], "grade_unknown"],
            "no earned credit" => [["completed_milli" => 0], "no_credit"],
            "no course publication" => [["course_version_id" => null], "course_version_unknown"],
            "different course publication" => [
                ["course_version_id" => self::id(99)],
                "course_version_differs",
            ],
        ];
    }

    public function testMissingTransferGradeDoesNotBecomeAPendingInstitutionalRegistration(): void
    {
        [$work, $requirements, $effective] = $this->inputs();
        $work = array_replace($work, [
            'credit_type' => 'transfer', 'grade_recorded' => false, 'grade' => null,
            'completed_milli' => 0, 'quality_points_milli' => 0,
        ]);
        self::assertSame('grade_unknown', $this->first($work, $requirements, $effective)['status']);
    }

    public function testPendingGradeClassificationIsConsistentForPagedCandidatesAndAllocation(): void
    {
        [$work, $requirements, $effective] = $this->inputs();
        foreach (['institutional', 'transfer'] as $origin) {
            foreach ([0, 8400] as $quality) {
                $item = array_replace($work, [
                    'credit_type' => $origin, 'grade_recorded' => false, 'grade' => null,
                    'completed_milli' => 0, 'quality_points_milli' => $quality,
                ]);
                $expected = $origin === 'institutional' && $quality === 0 ? 'in_progress' : 'grade_unknown';
                self::assertSame($expected, $this->first($item, $requirements, $effective)['status']);
                $allocation = new CourseMatchEvaluator()->allocation([$item], $requirements, $effective);
                self::assertSame($expected, $allocation[0]['requirement_matches'][0]['status']);
            }
        }
    }

    #[DataProvider("states")]
    public function testRecordsExplainWhyTheyCannotYetBeCandidates(array $changes, string $expected): void
    {
        [$work, $requirements, $effective] = $this->inputs();
        $match = $this->first(array_replace($work, $changes), $requirements, $effective);
        self::assertSame($expected, $match["status"]);
        self::assertNotEmpty($match["explanation"]);
    }

    public function testGradeDefinitionsAndScalesAreNeverGuessedOrConverted(): void
    {
        [$work, $requirements, $effective] = $this->inputs();
        $work["grade"]["passes"] = false;
        self::assertSame("not_passing", $this->first($work, $requirements, $effective)["status"]);
        $work["grade"]["passes"] = true;
        $work["grade"]["scale_version_id"] = self::id(99);
        self::assertSame("scale_differs", $this->first($work, $requirements, $effective)["status"]);
        $work["grade"]["scale_version_id"] = null;
        self::assertSame("scale_unknown", $this->first($work, $requirements, $effective)["status"]);
        $work["grade"]["scale_version_id"] = self::id(3);
        $requirements["grade_scale"] = null;
        self::assertSame("scale_unknown", $this->first($work, $requirements, $effective)["status"]);
        $requirements["group_details"][self::id(4)]["definition"]["min_course_grade_points_milli"] = null;
        self::assertSame("candidate", $this->first($work, $requirements, $effective)["status"]);
    }

    public function testWaiversLeaveEarnedWorkUnchangedAndSubstitutionsKeepTheExactApprovedVersion(): void
    {
        [$work, $requirements, $effective] = $this->inputs();
        $evaluator = new CourseMatchEvaluator();
        $effective["waived_course_ids"] = [$work["course_id"]];
        $page = $evaluator->page([$work], $requirements, $effective);
        self::assertSame("waived", $page[0]["requirement_matches"][0]["status"]);
        self::assertSame($work, array_intersect_key($page[0], $work));
        $effective["waived_course_ids"] = [];
        $effective["substitutions"][$work["course_id"]] = [
            "course_id" => self::id(20),
            "version_id" => self::id(21),
        ];
        $work["course_id"] = self::id(20);
        $work["course_version_id"] = self::id(21);
        $match = $this->first($work, $requirements, $effective);
        self::assertTrue($match["via_substitution"]);
        self::assertSame(self::id(1), $match["required_course_id"]);
        self::assertSame("candidate", $match["status"]);
        $work["course_version_id"] = self::id(22);
        self::assertSame("course_version_differs", $this->first($work, $requirements, $effective)["status"]);
    }

    public function testConflictsRemainVisibleAndCourseCodesCannotMatchAnotherIdentity(): void
    {
        [$work, $requirements, $effective] = $this->inputs();
        $effective["substitution_conflicts"][$work["course_id"]] = "Needs review";
        self::assertSame("approval_conflict", $this->first($work, $requirements, $effective)["status"]);
        $work["course_id"] = self::id(99);
        $work["course_code"] = "MATH.101";
        $page = new CourseMatchEvaluator()->page([$work], $requirements, $effective);
        self::assertSame([], $page[0]["requirement_matches"]);
    }

    public function testOverlappingCandidatesAreNotGreedilyAllocatedAndOutputIsBounded(): void
    {
        [$work, $requirements, $effective] = $this->inputs();
        $group = $requirements["group_details"][self::id(4)];
        // Two target courses per group may both use this one approved alternative.
        $other = self::id(8);
        $group["definition"]["courses"][] = ["course_id" => $other, "version_id" => self::id(9)];
        $group["definition"]["rules"][] = ["mode" => "pool", "course_ids" => [$other]];
        $group["course_details"][$other] = ["code" => "ENG.101", "title" => "Retained English"];
        $effective["substitutions"][$other] = [
            "course_id" => $work["course_id"],
            "version_id" => $work["course_version_id"],
        ];
        $requirements["group_details"] = [];
        for ($i = 10; $i < 35; $i++) {
            $requirements["group_details"][self::id($i)] = $group;
        }
        $evaluator = new CourseMatchEvaluator();
        $first = $evaluator->page([$work], $requirements, $effective);
        self::assertCount(25, $first[0]["requirement_matches"]);
        self::assertTrue($first[0]["more_requirement_matches"]);
        self::assertSame($first, $evaluator->page([$work], $requirements, $effective));
        self::assertSame(3000, $first[0]["completed_milli"]);
        self::assertArrayNotHasKey("applied_credits_milli", $first[0]);
    }

    public function testRecheckingAnEnrichedPageReplacesEarlierExplanations(): void
    {
        [$work, $requirements, $effective] = $this->inputs();
        $evaluator = new CourseMatchEvaluator();
        $first = $evaluator->page([$work], $requirements, $effective);
        $effective["groups"][self::id(4)]["min_course_grade_points_milli"] = 3000;
        $again = $evaluator->page($first, $requirements, $effective);
        self::assertSame("insufficient_grade", $again[0]["requirement_matches"][0]["status"]);
    }

    public function testACompletedZeroCreditCourseCanBeACandidateWithoutInventingCredits(): void
    {
        [$work, $requirements, $effective] = $this->inputs();
        $work["attempted_milli"] = 0;
        $work["completed_milli"] = 0;
        $work["quality_points_milli"] = 0;
        $page = new CourseMatchEvaluator()->page([$work], $requirements, $effective);
        self::assertSame("candidate", $page[0]["requirement_matches"][0]["status"]);
        self::assertSame(0, $page[0]["completed_milli"]);
    }

    public function testAnExplicitZeroGradeFloorNeedsPassingFactsButNoScaleConversion(): void
    {
        [$work, $requirements, $effective] = $this->inputs();
        $effective["groups"][self::id(4)]["min_course_grade_points_milli"] = 0;
        $work["grade"]["scale_version_id"] = null;
        self::assertSame("candidate", $this->first($work, $requirements, $effective)["status"]);
        $work["grade"]["passes"] = false;
        self::assertSame("not_passing", $this->first($work, $requirements, $effective)["status"]);
    }

    public function testAnUnboundedPageIsRejected(): void
    {
        [$work, $requirements, $effective] = $this->inputs();
        $this->expectException(InvalidArgumentException::class);
        new CourseMatchEvaluator()->page(array_fill(0, 21, $work), $requirements, $effective);
    }

    public function testNamedReviewExplainsEveryAttemptWithoutInventingAPlacementOrMissingChoice(): void
    {
        [$work, $r, $e] = $this->inputs();
        $group = self::id(4);
        $other = self::id(8);
        $r['group_details'][$group]['definition']['courses'][] = [
            'course_id' => $other,
            'version_id' => self::id(9),
        ];
        $r['group_details'][$group]['definition']['rules'][] = ['mode' => 'choose', 'course_ids' => [$other]];
        $r['group_details'][$group]['course_details'][$other] = [
            'code' => 'ENG.101',
            'title' => 'Retained English',
        ];
        $changes = [
            [],
            ['grade_recorded' => false, 'completed_milli' => 0, 'grade' => null, 'quality_points_milli' => 0],
            ['grade' => array_replace($work['grade'], ['points_milli' => 2000])],
            ['course_version_id' => null],
            ['status' => 'W'],
        ];
        $attempts = [];
        foreach ($changes as $i => $change) {
            $attempts[] = array_replace($work, $change, ['id' => self::id(100 + $i)]);
        }
        $captured = serialize([$attempts, $r, $e]);
        $evaluator = new CourseMatchEvaluator();
        $items = $evaluator->allocation($attempts, $r, $e);
        $rows = $evaluator->namedReview($r, $items, [['id' => $group, 'placements' => []]], [], false)[
        $group
        ];
        self::assertSame(
            ['candidate', 'in_progress', 'insufficient_grade', 'course_version_unknown', 'dropped'],
            array_column($rows[0]['attempts'], 'status'),
        );
        self::assertSame(array_fill(0, 5, null), array_column($rows[0]['attempts'], 'selected'));
        self::assertSame('not_established', $rows[0]['placement']);
        self::assertTrue($rows[0]['required']);
        self::assertFalse($rows[1]['required']);
        self::assertSame([], $rows[1]['attempts']);
        self::assertSame($captured, serialize([$attempts, $r, $e]));
    }

    public function testNamedReviewPreservesWaiversAndEveryTiedSubstitutionAlternative(): void
    {
        [$work, $r, $e] = $this->inputs();
        $group = self::id(4);
        $target = $work['course_id'];
        $e['substitutions'][$target] = ['course_id' => self::id(20), 'version_id' => self::id(21)];
        $work['course_id'] = self::id(20);
        $work['course_version_id'] = self::id(21);
        $second = array_replace($work, ['id' => self::id(22)]);
        $evaluator = new CourseMatchEvaluator();
        $items = $evaluator->allocation([$work, $second], $r, $e);
        $plan = [
            [
                'id' => $group,
                'placements' => [
                    ['target_course_id' => $target, 'work_options' => [[$work['id']], [$second['id']]]],
                ],
            ],
        ];
        $row = $evaluator->namedReview($r, $items, $plan, [], true)[$group][0];
        self::assertSame('MATH.101', $row['course_code']);
        self::assertSame('proposed', $row['placement']);
        self::assertSame([true, true], array_column($row['attempts'], 'selected'));
        self::assertSame([true, true], array_column($row['attempts'], 'via_substitution'));
        $waived = $evaluator->namedReview($r, [], [['id' => $group, 'placements' => []]], [$target], true)[
        $group
        ][0];
        self::assertTrue($waived['waived']);
        self::assertSame('not_used', $waived['placement']);
        self::assertSame([], $waived['attempts']);
    }

    public function testNamedReviewRejectsPartialPlansAndUnexplainedOrDuplicateEvidence(): void
    {
        [$work, $r, $e] = $this->inputs();
        $evaluator = new CourseMatchEvaluator();
        $items = $evaluator->allocation([$work], $r, $e);
        $plan = [
            [
                'id' => self::id(4),
                'placements' => [
                    ['target_course_id' => $work['course_id'], 'work_options' => [[$work['id']]]],
                ],
            ],
        ];
        $cases = [[$items, $plan, false], [[], $plan, true], [[$items[0], $items[0]], $plan, true]];
        foreach ($cases as [$matches, $placements, $established]) {
            try {
                $evaluator->namedReview($r, $matches, $placements, [], $established);
                self::fail('Unexplained placement evidence was accepted.');
            } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
                self::assertTrue(true);
            }
        }
        $this->expectException(\Domain\DegreeAudit\Exception\AllocationBudgetExhaustedException::class);
        $evaluator->namedReview($r, array_fill(0, 201, $items[0]), [], [], false);
    }

    public static function eligibilityCases(): array
    {
        return [
            ["institutional", "institutional", "2020-01-01", "candidate"],
            ["institutional", "transfer", "2020-01-01", "origin_excluded"],
            ["transfer", "institutional", "2020-01-01", "origin_excluded"],
            ["transfer", "transfer", "2024-02-29", "candidate"],
            ["any", "institutional", null, "completion_date_unknown"],
            ["any", "transfer", "2019-12-31", "completed_before_window"],
            ["any", "transfer", "2024-03-01", "completed_after_window"],
        ];
    }

    #[DataProvider("eligibilityCases")]
    public function testOriginAndActualCompletionGateNamedAndAllocationCandidates(
        string $requiredOrigin,
        string $origin,
        ?string $completed,
        string $expected,
    ): void {
        [$work, $requirements, $effective] = $this->inputs();
        $work["credit_type"] = $origin;
        $work["completed_on"] = $completed;
        $work["academic_on"] = "2022-01-01";
        $requirements["group_details"][self::id(4)]["definition"]["work_eligibility"] = [
            "credit_origin" => $requiredOrigin,
            "completed_from" => "2020-01-01",
            "completed_through" => "2024-02-29",
        ];
        self::assertSame($expected, $this->first($work, $requirements, $effective)["status"]);
        $allocation = new CourseMatchEvaluator()->allocation([$work], $requirements, $effective);
        self::assertSame($expected, $allocation[0]["requirement_matches"][0]["status"]);
        // A waiver remains a waiver; it does not invent dates or change this record's credit.
        $effective["waived_course_ids"] = [$work["course_id"]];
        self::assertSame("waived", $this->first($work, $requirements, $effective)["status"]);
    }

    public function testApprovedReplacementCannotBypassReviewDateExpiration(): void
    {
        [$work, $r, $e] = $this->inputs();
        $target = $work["course_id"];
        $work["course_id"] = self::id(22);
        $work["course_version_id"] = self::id(23);
        $work["completed_on"] = "2025-08-10";
        $e["substitutions"][$target] = [
            "course_id" => $work["course_id"],
            "version_id" => $work["course_version_id"],
        ];
        $r["group_details"][self::id(4)]["definition"]["work_eligibility"] = array_replace(
            \Domain\DegreeAudit\ValueObject\GroupWorkEligibility::DEFAULT,
            ["max_age_months_at_evaluation" => 12],
        );
        self::assertSame("evaluation_date_unknown", $this->first($work, $r, $e)["status"]);
        $work["grade"]["passes"] = false;
        self::assertSame("not_passing", $this->first($work, $r, $e)["status"]);
        $work["grade"]["passes"] = true;
        $e["evaluated_on"] = "2026-08-10";
        self::assertSame("candidate", $this->first($work, $r, $e)["status"]);
        $e["evaluated_on"] = "2026-08-11";
        self::assertSame("completion_expired", $this->first($work, $r, $e)["status"]);
    }

    public function testApprovedReplacementMustSatisfyTheTargetsOriginAndDateRestrictions(): void
    {
        [$work, $requirements, $effective] = $this->inputs();
        $target = $work["course_id"];
        $work["course_id"] = self::id(22);
        $work["course_version_id"] = self::id(23);
        $work["credit_type"] = "transfer";
        $effective["substitutions"][$target] = [
            "course_id" => $work["course_id"],
            "version_id" => $work["course_version_id"],
        ];
        $requirements["group_details"][self::id(4)]["definition"]["work_eligibility"] = [
            "credit_origin" => "institutional",
            "completed_from" => null,
            "completed_through" => null,
        ];
        self::assertSame(
            "origin_excluded",
            $this->first($work, $requirements, $effective)["status"],
        );
    }
    public function testUnknownCompletionDoesNotHideKnownFailureOrInsufficientGrade(): void
    {
        [$work, $requirements, $effective] = $this->inputs();
        $requirements["group_details"][self::id(4)]["definition"]["work_eligibility"] = [
            "credit_origin" => "any", "completed_from" => "2020-01-01", "completed_through" => null,
        ];
        $work["grade"]["points_milli"] = 2000;
        self::assertSame("insufficient_grade", $this->first($work, $requirements, $effective)["status"]);
        $work["grade"]["passes"] = false;
        $work["completed_milli"] = 0;
        $work["quality_points_milli"] = 0;
        self::assertSame("not_passing", $this->first($work, $requirements, $effective)["status"]);
        $work["grade_recorded"] = false;
        $work["grade"] = null;
        self::assertSame("in_progress", $this->first($work, $requirements, $effective)["status"]);
    }

    public function testCourseAgeChecksUseTheRecordedPursuitStartAndPreserveGradePrecedence(): void
    {
        [$work, $requirements, $effective] = $this->inputs();
        $policy = \Domain\DegreeAudit\ValueObject\GroupWorkEligibility::DEFAULT;
        $policy["max_age_months_at_pursuit_start"] = 60;
        $requirements["group_details"][self::id(4)]["definition"]["work_eligibility"] = $policy;
        $work["completed_on"] = "2021-08-10";
        self::assertSame(
            "pursuit_start_unknown",
            $this->first($work, $requirements, $effective)["status"],
        );
        $work["grade"]["passes"] = false;
        self::assertSame("not_passing", $this->first($work, $requirements, $effective)["status"]);
        $work["grade"]["passes"] = true;
        $work["grade"]["points_milli"] = 1000;
        self::assertSame(
            "insufficient_grade",
            $this->first($work, $requirements, $effective)["status"],
        );
        $work["grade"]["points_milli"] = 2800;
        $effective["pursuit_started_on"] = "2026-08-10";
        self::assertSame("candidate", $this->first($work, $requirements, $effective)["status"]);
        $work["completed_on"] = "2021-08-09";
        self::assertSame(
            "completion_too_old",
            $this->first($work, $requirements, $effective)["status"],
        );
        $effective["substitutions"] = [
            self::id(1) => ["course_id" => self::id(77), "version_id" => self::id(78)],
        ];
        $work["course_id"] = self::id(77);
        $work["course_version_id"] = self::id(78);
        self::assertSame(
            "completion_too_old",
            $this->first($work, $requirements, $effective)["status"],
        );
    }
}
