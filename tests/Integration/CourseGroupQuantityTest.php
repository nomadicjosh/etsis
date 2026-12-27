<?php

declare(strict_types=1);

require_once dirname(__DIR__) . "/Support/ReusableGroupFixture.php";
use Domain\DegreeAudit\ValueObject\CourseGroupDefinition;
use Domain\DegreeAudit\ValueObject\CourseGroupDefinitionV2;
use Domain\Gradebook\GradeDefinition;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
final class CourseGroupQuantityTest extends TestCase
{
    private function definition(ReusableGroupFixture $f): array
    {
        $d = $f->groupDefinition;
        unset($d["min_gpa_milli"]);
        return $d + [
            "requirement_type" => "credits",
            "min_courses" => 0,
            "min_course_grade_points_milli" => 2000,
            "max_course_grade_points_milli" => 4000,
            "grade_scale_program_id" => null,
        ];
    }
    public function testCardOriginPublicationPreservesEarlierVersionsAndOriginalReceipts(): void
    {
        $f = new ReusableGroupFixture();
        $old = $f->groups->version($f->group, $f->groupVersion);
        $d = $this->definition($f);
        $d["rules"][0]["credit_origin"] = "institutional";
        $f->groups->save($f->group, 0, new CourseGroupDefinitionV2($d));
        $review = $f->groups->review($f->group, "Fictional card-origin publication.");
        $receipt = $f->groups->publish($f->group, $review["review_token"]);
        $version = new EntityId($receipt["operation_id"]);
        self::assertSame(
            "institutional",
            $f->groups->version($f->group, $version)["definition"]["rules"][0]["credit_origin"],
        );
        self::assertSame($old, $f->groups->version($f->group, $f->groupVersion));
        $d["rules"][0]["credit_origin"] = "transfer";
        $f->groups->save($f->group, 1, new CourseGroupDefinitionV2($d));
        $f->sis->clock->time = $f->sis->clock->time->modify("+1 day");
        $events = $f->sis->sql->rows("sis_history_events");
        self::assertSame($receipt, $f->groups->publish($f->group, $review["review_token"]));
        self::assertSame($events, $f->sis->sql->rows("sis_history_events"));
        self::assertSame(
            "institutional",
            $f->groups->version($f->group, $version)["definition"]["rules"][0]["credit_origin"],
        );
    }

    public function testCardGradePublicationPreservesEarlierVersionsAndOriginalReceipts(): void
    {
        $f = new ReusableGroupFixture();
        $old = $f->groups->version($f->group, $f->groupVersion);
        $d = $this->definition($f);
        $d["rules"][0]["min_course_grade_points_milli"] = 3500;
        $f->groups->save($f->group, 0, new CourseGroupDefinitionV2($d));
        $review = $f->groups->review($f->group, "Fictional card-grade publication.");
        $receipt = $f->groups->publish($f->group, $review["review_token"]);
        $version = new EntityId($receipt["operation_id"]);
        self::assertSame(
            3500,
            $f->groups->version($f->group, $version)["definition"]["rules"][0][
                "min_course_grade_points_milli"
            ],
        );
        self::assertSame($old, $f->groups->version($f->group, $f->groupVersion));
        $d["rules"][0]["min_course_grade_points_milli"] = 3000;
        $f->groups->save($f->group, 1, new CourseGroupDefinitionV2($d));
        $f->sis->clock->time = $f->sis->clock->time->modify("+1 day");
        $events = $f->sis->sql->rows("sis_history_events");
        self::assertSame($receipt, $f->groups->publish($f->group, $review["review_token"]));
        self::assertSame($events, $f->sis->sql->rows("sis_history_events"));
        self::assertSame(
            3500,
            $f->groups->version($f->group, $version)["definition"]["rules"][0][
                "min_course_grade_points_milli"
            ],
        );
    }

    public function testCreditListThresholdPublishesAndReplaysWithoutChangingEarlierDefinitions(): void
    {
        $f = new ReusableGroupFixture();
        $old = $f->groups->version($f->group, $f->groupVersion);
        $events = $f->sis->sql->rows("sis_history_events");
        $d = $this->definition($f);
        $d["min_course_grade_points_milli"] = null;
        $d["rules"] = [[
            "id" => EntityId::generate()->value,
            "mode" => "credits", "minimum_courses" => 0, "minimum_credits_milli" => 6000,
            "course_ids" => array_column($d["courses"], "course_id"),
        ]];
        $f->groups->save($f->group, 0, new CourseGroupDefinitionV2($d));
        $version = $f->publishGroup();
        $published = $f->groups->version($f->group, $version);
        self::assertSame(2, $published["schema_version"]);
        self::assertSame(6000, $published["definition"]["rules"][0]["minimum_credits_milli"]);
        $facts = new \Domain\DegreeAudit\ValueObject\CourseGroupAuthoringFacts(
            new CourseGroupDefinitionV2($d),
            $published["course_details"],
        )->describe();
        self::assertSame(6000, $facts["rules"][0]["minimum_credits_milli"]);
        self::assertArrayNotHasKey("course_ids", $facts["rules"][0]);
        $d["rules"][0]["minimum_credits_milli"] = 3000;
        $f->groups->save($f->group, 1, new CourseGroupDefinitionV2($d));
        $f->publishGroup();
        self::assertSame($published, $f->groups->version($f->group, $version));
        self::assertSame($old, $f->groups->version($f->group, $f->groupVersion));
        foreach ($events as $event) {
            self::assertSame($event, $f->sis->sql->one("sis_history_events", ["id" => $event["id"]]));
        }
    }
    public function testCreditsAndCourseCountPublishAsDifferentGroupChoicesWithoutChangingOldVersions(): void
    {
        $f = new ReusableGroupFixture();
        $old = $f->groups->version($f->group, $f->groupVersion);
        $d = $this->definition($f);
        $f->groups->save($f->group, 0, new CourseGroupDefinitionV2($d));
        $v = $f->publishGroup();
        $credits = $f->groups->version($f->group, $v);
        self::assertSame(2, $credits["schema_version"]);
        self::assertSame("credits", $credits["definition"]["requirement_type"]);
        self::assertSame(2000, $credits["definition"]["min_course_grade_points_milli"]);
        $d["requirement_type"] = "courses";
        $d["min_credits_milli"] = 0;
        $d["min_courses"] = 4;
        $f->groups->save($f->group, 1, new CourseGroupDefinitionV2($d));
        $count = $f->publishGroup();
        self::assertSame(4, $f->groups->version($f->group, $count)["definition"]["min_courses"]);
        self::assertSame($old, $f->groups->version($f->group, $f->groupVersion));
        self::assertSame($credits, $f->groups->version($f->group, $v));
    }
    public function testPerCoursePointFloorUsesGradeDefinitionUnitsRatherThanAverageOrWeightedQualityPoints(): void
    {
        $f = new ReusableGroupFixture();
        $d = $this->definition($f);
        $g = new CourseGroupDefinitionV2($d);
        self::assertFalse(
            $g->permitsCompletedGrade(new GradeDefinition(EntityId::generate(), "C-", 1999, true, true)),
        );
        self::assertTrue(
            $g->permitsCompletedGrade(new GradeDefinition(EntityId::generate(), "C", 2000, true, true)),
        );
        self::assertTrue(
            $g->permitsCompletedGrade(new GradeDefinition(EntityId::generate(), "A", 4000, true, true)),
        );
        self::assertFalse(
            $g->permitsCompletedGrade(new GradeDefinition(EntityId::generate(), "F", 2000, false, true)),
        );
        $d["min_course_grade_points_milli"] = null;
        self::assertTrue(
            new CourseGroupDefinitionV2($d)->permitsCompletedGrade(
                new GradeDefinition(EntityId::generate(), "P", 0, true, false),
            ),
        );
        self::assertArrayNotHasKey("min_gpa_milli", $g->definition);
    }
    public function testInvalidMixedQuantityFractionalCountsAndAmbiguousGpaAreRejected(): void
    {
        $f = new ReusableGroupFixture();
        $base = $this->definition($f);
        $cases = [];
        $d = $base;
        $d["min_courses"] = 2;
        $cases[] = $d;
        $d = $base;
        $d["requirement_type"] = "courses";
        $d["min_courses"] = 2;
        $cases[] = $d;
        $d["min_credits_milli"] = 0;
        $d["min_courses"] = 2.5;
        $cases[] = $d;
        $d = $base;
        $d["min_course_grade_points_milli"] = "2.0";
        $cases[] = $d;
        // A group GPA minimum is an explicit current rule: positive whole thousandths within the scale.
        foreach ([0, 4001, "2.0", null] as $average) {
            $d = $base;
            $d["min_gpa_milli"] = $average;
            $cases[] = $d;
        }
        foreach ($cases as $d) {
            try {
                new CourseGroupDefinitionV2($d);
                self::fail("Ambiguous group contract accepted.");
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
        $base["requirement_type"] = "courses";
        $base["min_credits_milli"] = 0;
        $base["min_courses"] = 6;
        $this->expectException(InvalidArgumentException::class);
        new CourseGroupDefinitionV2($base)->assertPublishable();
    }
    public function testGroupGpaMinimumPublishesAsItsOwnRuleWithoutChangingEarlierVersions(): void
    {
        $f = new ReusableGroupFixture();
        $old = $f->groups->version($f->group, $f->groupVersion);
        $d = $this->definition($f);
        $d["min_gpa_milli"] = 2500;
        $f->groups->save($f->group, 0, new CourseGroupDefinitionV2($d));
        $review = $f->groups->review($f->group, "Fictional group GPA publication.");
        self::assertSame(2500, $review["definition"]["min_gpa_milli"] ?? null);
        $receipt = $f->groups->publish($f->group, $review["review_token"]);
        $published = $f->groups->version($f->group, new EntityId($receipt["operation_id"]))["definition"];
        self::assertSame(2500, $published["min_gpa_milli"]);
        // The per-course floor stays separate from the group average.
        self::assertSame(2000, $published["min_course_grade_points_milli"]);
        self::assertSame($old, $f->groups->version($f->group, $f->groupVersion));
        unset($d["min_gpa_milli"]);
        $f->groups->save($f->group, 1, new CourseGroupDefinitionV2($d));
        $next = $f->groups->publish($f->group, $f->groups->review($f->group, "Fictional removal.")["review_token"]);
        self::assertArrayNotHasKey(
            "min_gpa_milli",
            $f->groups->version($f->group, new EntityId($next["operation_id"]))["definition"],
        );
        self::assertSame($published, $f->groups->version($f->group, new EntityId($receipt["operation_id"]))["definition"]);
    }
    public function testCreditLimitsAndSequencesPublishAsTheirOwnRulesWithoutChangingEarlierVersions(): void
    {
        $f = new ReusableGroupFixture();
        $d = $this->definition($f);
        $d["max_pass_fail_credits_milli"] = 3000;
        $d["max_transfer_credits_milli"] = 6000;
        $d["sequences"] = [[
            "id" => EntityId::generate()->value,
            "first_course_id" => $d["courses"][0]["course_id"],
            "then_course_id" => $d["courses"][1]["course_id"],
            "same_term" => true,
        ]];
        $f->groups->save($f->group, 0, new CourseGroupDefinitionV2($d));
        $receipt = $f->groups->publish($f->group, $f->groups->review($f->group, "Fictional rules.")["review_token"]);
        $published = $f->groups->version($f->group, new EntityId($receipt["operation_id"]))["definition"];
        self::assertSame([3000, 6000], [
            $published["max_pass_fail_credits_milli"], $published["max_transfer_credits_milli"],
        ]);
        self::assertEquals($d["sequences"], $published["sequences"]);
        $d["max_pass_fail_credits_milli"] = 0;
        unset($d["sequences"], $d["max_transfer_credits_milli"]);
        $f->groups->save($f->group, 1, new CourseGroupDefinitionV2($d));
        $next = $f->groups->publish($f->group, $f->groups->review($f->group, "Fictional change.")["review_token"]);
        $later = $f->groups->version($f->group, new EntityId($next["operation_id"]))["definition"];
        self::assertSame(0, $later["max_pass_fail_credits_milli"]);
        self::assertArrayNotHasKey("sequences", $later);
        // The earlier publication, and any audit selecting it, keeps its own limits and order.
        $earlier = $f->groups->version($f->group, new EntityId($receipt["operation_id"]))["definition"];
        self::assertSame($published, $earlier);
        $d["max_pass_fail_credits_milli"] = $d["min_credits_milli"];
        $f->groups->save($f->group, 2, new CourseGroupDefinitionV2($d));
        $this->expectException(\InvalidArgumentException::class);
        $f->groups->review($f->group, "Fictional limit equal to the total.");
    }
    public function testSchemaOneDoesNotReinterpretNewThresholdsAndAcceptedOldReceiptsRemainValid(): void
    {
        $f = new ReusableGroupFixture();
        $review = $f->groups->review($f->group, "Fictional old grammar");
        $receipt = $f->groups->publish($f->group, $review["review_token"]);
        $prefix = $f->sis->sql->rows("sis_history_events");
        $d = $this->definition($f);
        $f->groups->save($f->group, 0, new CourseGroupDefinitionV2($d));
        $v = $f->publishGroup();
        self::assertSame($prefix, array_slice($f->sis->sql->rows("sis_history_events"), 0, count($prefix)));
        self::assertSame($receipt, $f->groups->publish($f->group, $review["review_token"]));
        try {
            new CourseGroupDefinition($d);
            self::fail("Version 2 was read as version 1.");
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }
        $event = \Domain\DegreeAudit\Event\CourseGroupWasPublished::occur(
            new \Domain\DegreeAudit\ValueObject\CourseGroupPublicationId($f->group->value),
            ["version_id" => $v->value, "previous_version_id" => $f->groupVersion->value, "definition" => $d],
            ["__aggregate_type" => "course_group_publication"],
        )->withPlayhead(4);
        $this->expectException(\Domain\Shared\EventSourcing\CorruptHistoryException::class);
        new \Infrastructure\EventSourcing\HistoricalSchemaRegistry()->describe($event);
    }
    public function testMaximumDefaultsOnlyBeforeSetupAndUsesTheLargestConfiguredGrade(): void
    {
        $f = new ReusableGroupFixture();
        self::assertSame(
            ["maximum_milli" => 4000, "is_default" => true],
            array_intersect_key(
                $f->groups->view($f->group)["grade_point_scale"],
                array_flip(["maximum_milli", "is_default"]),
            ),
        );
        $gradeRows = [
            [
                "code" => "P",
                "min_score_milli" => null,
                "max_score_milli" => null,
                "points_milli" => 0,
                "passes" => true,
                "counts_gpa" => false,
            ],
        ];
        $f->sis->gradeScale($gradeRows);
        self::assertSame(
            ["maximum_milli" => 0, "is_default" => false],
            array_intersect_key(
                $f->groups->view($f->group)["grade_point_scale"],
                array_flip(["maximum_milli", "is_default"]),
            ),
        );
        $gradeRows[] = [
            "code" => "A+",
            "min_score_milli" => null,
            "max_score_milli" => null,
            "points_milli" => 4300,
            "passes" => true,
            "counts_gpa" => true,
        ];
        $gradeRows[] = [
            "code" => "C",
            "min_score_milli" => null,
            "max_score_milli" => null,
            "points_milli" => 1700,
            "passes" => true,
            "counts_gpa" => true,
        ];
        $f->sis->gradeScale($gradeRows);
        self::assertSame(
            ["maximum_milli" => 4300, "is_default" => false],
            array_intersect_key(
                $f->groups->page()["grade_point_scale"],
                array_flip(["maximum_milli", "is_default"]),
            ),
        );
        $d = $this->definition($f);
        $d["max_course_grade_points_milli"] = 4300;
        $d["min_course_grade_points_milli"] = 1700;
        $f->groups->save($f->group, 0, new CourseGroupDefinitionV2($d));
        $v = $f->publishGroup();
        self::assertSame(
            4300,
            $f->groups->version($f->group, $v)["definition"]["max_course_grade_points_milli"],
        );
        self::assertTrue(
            new CourseGroupDefinitionV2($d)->permitsCompletedGrade(
                new GradeDefinition(EntityId::generate(), "C", 1700, true, true),
            ),
        );
        $d["min_course_grade_points_milli"] = 4301;
        $this->expectException(InvalidArgumentException::class);
        new CourseGroupDefinitionV2($d);
    }
    public function testChangedScaleInvalidatesReviewWithoutChangingEarlierPublicationsOrAcceptedRetries(): void
    {
        $f = new ReusableGroupFixture();
        $d = $this->definition($f);
        $f->groups->save($f->group, 0, new CourseGroupDefinitionV2($d));
        $oldReview = $f->groups->review($f->group, "Fictional four-point scale");
        $receipt = $f->groups->publish($f->group, $oldReview["review_token"]);
        $published = $f->groups->version($f->group, new EntityId($receipt["operation_id"]));
        $stale = $f->groups->review($f->group, "Fictional pending review");
        $f->sis->gradeScale([
            [
                "code" => "A",
                "min_score_milli" => null,
                "max_score_milli" => null,
                "points_milli" => 5000,
                "passes" => true,
                "counts_gpa" => true,
            ],
        ]);
        $events = $f->sis->sql->rows("sis_history_events");
        try {
            $f->groups->publish($f->group, $stale["review_token"]);
            self::fail("Changed grading scale was silently accepted.");
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertTrue(true);
        }
        self::assertSame($events, $f->sis->sql->rows("sis_history_events"));
        self::assertSame($receipt, $f->groups->publish($f->group, $oldReview["review_token"]));
        self::assertSame($published, $f->groups->version($f->group, new EntityId($receipt["operation_id"])));
        self::assertSame(5000, $f->groups->view($f->group)["grade_point_scale"]["maximum_milli"]);
        $this->expectException(\Domain\Shared\Exception\ConcurrentModificationException::class);
        $f->groups->review($f->group, "Fictional stale draft scale");
    }
    public function testClientCannotChooseAnUnconfiguredMaximum(): void
    {
        $f = new ReusableGroupFixture();
        $d = $this->definition($f);
        $d["max_course_grade_points_milli"] = 5000;
        $this->expectException(\Domain\Shared\Exception\ConcurrentModificationException::class);
        $f->groups->save($f->group, 0, new CourseGroupDefinitionV2($d));
    }

    public function testEligibilityPublicationStalesReviewsAndPreservesEarlierDefinitionsAndFacts(): void
    {
        $f = new ReusableGroupFixture();
        $old = $f->groups->version($f->group, $f->groupVersion);
        $events = $f->sis->sql->rows("sis_history_events");
        $d = $this->definition($f);
        $d["work_eligibility"] = [
            "credit_origin" => "institutional",
            "completed_from" => "2020-01-01",
            "completed_through" => null,
        ];
        $f->groups->save($f->group, 0, new CourseGroupDefinitionV2($d));
        $review = $f->groups->review($f->group, "Fictional eligibility approval.");
        $d["work_eligibility"]["completed_through"] = "2026-08-10";
        $f->groups->save($f->group, 1, new CourseGroupDefinitionV2($d));
        try {
            $f->groups->publish($f->group, $review["review_token"]);
            self::fail("A changed eligibility policy reused a publication review.");
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertSame($events, $f->sis->sql->rows("sis_history_events"));
        }
        $version = $f->publishGroup();
        $published = $f->groups->version($f->group, $version);
        self::assertEquals($d["work_eligibility"], $published["definition"]["work_eligibility"]);
        $facts = new \Domain\DegreeAudit\ValueObject\CourseGroupAuthoringFacts(
            new CourseGroupDefinitionV2($d),
            $published["course_details"],
        )->describe();
        self::assertEquals($d["work_eligibility"], $facts["work_eligibility"]);
        self::assertNotEmpty(
            \Domain\DegreeAudit\ValueObject\CourseGroupPlan::forDefinition(
                new CourseGroupDefinitionV2($d),
                $published["course_details"],
            )->warnings,
        );
        $d["work_eligibility"]["credit_origin"] = "transfer";
        $f->groups->save($f->group, 2, new CourseGroupDefinitionV2($d));
        $f->publishGroup();
        self::assertSame($published, $f->groups->version($f->group, $version));
        self::assertSame($old, $f->groups->version($f->group, $f->groupVersion));
        foreach ($events as $event) {
            self::assertSame(
                $event,
                $f->sis->sql->one("sis_history_events", ["id" => $event["id"]]),
            );
        }
    }
}
