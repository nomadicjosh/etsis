<?php

declare(strict_types=1);

namespace Tests\Integration;

require_once dirname(__DIR__) . "/Support/StudentRequirementsFixture.php";

use Domain\Catalog\Service\PublishedCourseReader;
use Domain\DegreeAudit\Repository\AcademicInputRepository;
use Domain\DegreeAudit\Service\AcademicInputService;
use Domain\DegreeAudit\Service\AcademicPolicyEvaluator;
use Domain\DegreeAudit\Service\AllocationGapAnalyzer;
use Domain\DegreeAudit\Service\CourseAllocationPlanner;
use Domain\DegreeAudit\Service\CourseMatchEvaluator;
use Domain\DegreeAudit\Service\GroupAllocationEvaluator;
use Domain\DegreeAudit\Service\PublishedRequirementsReader;
use Domain\DegreeAudit\Service\RequirementAdjustmentService;
use Domain\DegreeAudit\Service\RuleAllocationCompiler;
use Domain\DegreeAudit\Service\SavedCourseRulePreview;
use Domain\DegreeAudit\Service\StudentGroupAllocationService;
use Domain\DegreeAudit\ValueObject\AcademicInputInventory;
use Domain\DegreeAudit\ValueObject\AuditRequirementsV3;
use Domain\DegreeAudit\ValueObject\CourseGroupDefinition;
use Domain\DegreeAudit\ValueObject\CourseGroupDefinitionV2;
use Domain\Finance\ValueObject\Money;
use Domain\Registration\Section;
use Domain\Rules\Service\CourseRuleService;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlAcademicInputRepository;
use Infrastructure\Persistence\Repository\SqlCourseRuleRepository;
use Infrastructure\Persistence\Repository\SqlCourseSearchRepository;
use Infrastructure\Persistence\Repository\SqlRequirementAdjustmentRepository;
use Infrastructure\Persistence\Repository\SqlStudentRecordRepository;
use PHPUnit\Framework\TestCase;
use StudentRequirementsFixture;

final class StudentGroupAllocationTest extends TestCase
{
    private function adjustments(StudentRequirementsFixture $f): RequirementAdjustmentService
    {
        $s = $f->f->sis;
        return new RequirementAdjustmentService(
            new SqlRequirementAdjustmentRepository($s->sql),
            $f->service,
            new SqlStudentRecordRepository($s->sql),
            $f->f->history,
            $s->access,
            $s->transactions,
            $s->audit,
            $f->f->catalog->fixture->cipher,
            $s->clock,
            new PublishedRequirementsReader($f->f->history),
            new SqlCourseSearchRepository($s->sql),
            new \Domain\DegreeAudit\Service\StudentCurriculumContext($f->service, $s->specializations($f->f->history)),
            new \Domain\DegreeAudit\Service\SavedCourseRulePreview(new \Domain\Catalog\Service\PublishedCourseReader($f->f->history)),
            $s->academicInputs($f->service),
        );
    }
    private function service(
        StudentRequirementsFixture $f,
        ?AcademicInputRepository $repository = null,
        int $steps = 100000,
    ): StudentGroupAllocationService {
        $s = $f->f->sis;
        $students = new SqlStudentRecordRepository($s->sql);
        return new StudentGroupAllocationService(
            new AcademicInputService(
                new \Domain\DegreeAudit\Service\AcademicInputVerifier(
                    $repository ?? new SqlAcademicInputRepository($s->sql),
                    $s->academicCredits(),
                    $s->transferCredits(),
                    $s->enrollmentLedger(),
                    $s->importedCredits(),
                ),
                $students,
                $f->service,
                $s->transactions,
                $s->workPursuits(),
            ),
            $f->service,
            $this->adjustments($f),
            new GroupAllocationEvaluator(
                new CourseMatchEvaluator(),
                new AcademicPolicyEvaluator(),
                new CourseAllocationPlanner($steps),
                new AllocationGapAnalyzer(),
                new RuleAllocationCompiler(new CourseMatchEvaluator()),
                new \Domain\DegreeAudit\Service\AllocationCoverageReview(),
            ),
            $students,
            $s->transactions,
            new SavedCourseRulePreview(new PublishedCourseReader($f->f->history)),
            new \Domain\DegreeAudit\Service\GradingRepublicationVerifier(
                new \Domain\Gradebook\Service\RetainedGradingReader($f->f->history),
            ),
            new \Domain\DegreeAudit\Service\RetainedAttemptReader(
                new \Domain\Registration\Service\RetainedSectionReader($f->f->history),
            ),
        );
    }
    public function testSelectedRuleBackedRequirementsUseTheSameCapturedEligibilityAndWriteNothing(): void
    {
        $f = $this->institution();
        $this->work($f, 0);
        $s = $f->f->sis;
        $rules = new CourseRuleService(
            new SqlCourseRuleRepository($s->sql),
            new PublishedCourseReader($f->f->history),
            $s->access,
            $s->transactions,
            $s->audit,
            $s->clock,
        );
        $snapshot = $rules->save(null, null, "DA.FICTIONAL", "Fictional named identity", [
            "condition" => "AND",
            "rules" => [
                [
                    "id" => "course_id",
                    "operator" => "equal",
                    "value" => $f->f->groupDefinition["courses"][0]["course_id"],
                ],
            ],
        ]);
        $id = EntityId::generate();
        $d = CourseGroupDefinitionV2::blank("Fictional saved rule")->definition;
        $d["min_credits_milli"] = 3000;
        $d["rules"] = [
            [
                "id" => EntityId::generate()->value,
                "mode" => "credits",
                "minimum_courses" => 0,
                "minimum_credits_milli" => 3000,
                "course_ids" => [],
                "eligibility" => $snapshot,
            ],
        ];
        $f->f->groups->create($id, new CourseGroupDefinitionV2($d));
        $review = $f->f->groups->review($id, "Fictional rule publication");
        $version = $f->f->groups->publish($id, $review["review_token"])["operation_id"];
        $row = $f->f->degrees->view($f->f->degree);
        $d = $row["definition"];
        $d["groups"] = [["group_id" => $id->value, "version_id" => $version]];
        $f->f->degrees->save($f->f->degree, $row["revision"], new AuditRequirementsV3($d));
        $f->version = new EntityId($f->f->publishDegree()["operation_id"]);
        $f->assign();
        $before = $f->f->digest("sis_history_events");
        $result = $this->service($f)->preview($f->student, $f->assignment);
        self::assertSame("feasible", $result["outcome"]);
        self::assertSame(3000, $result["groups"][0]["placements"][0]["credits_milli"]);
        self::assertSame($before, $f->f->digest("sis_history_events"));
    }

    public function testPublishedSubstitutionAndRuleUseTheSameAwardWithoutAnyReadSideWrites(): void
    {
        $f = $this->institution();
        $this->work($f, 3);
        $s = $f->f->sis;
        $required = $f->f->groupDefinition["courses"][4];
        $replacement = $f->f->groupDefinition["courses"][3];
        $rules = new CourseRuleService(
            new SqlCourseRuleRepository($s->sql),
            new PublishedCourseReader($f->f->history),
            $s->access,
            $s->transactions,
            $s->audit,
            $s->clock,
        );
        $snapshot = $rules->save(null, null, "DA.FICTIONAL.SUBSTITUTE", "Fictional elective eligibility", [
            "condition" => "AND",
            "rules" => [["id" => "course_id", "operator" => "equal", "value" => $replacement["course_id"]]],
        ]);
        $group = EntityId::generate();
        $named = EntityId::generate();
        $dynamic = EntityId::generate();
        $d = CourseGroupDefinitionV2::blank("Fictional substitution and elective")->definition;
        $d["min_credits_milli"] = 3000;
        $d["courses"] = [$required];
        $d["rules"] = [
            [
                "id" => $named->value,
                "mode" => "all",
                "minimum_courses" => 1,
                "course_ids" => [$required["course_id"]],
            ],
            [
                "id" => $dynamic->value,
                "mode" => "credits",
                "minimum_courses" => 0,
                "minimum_credits_milli" => 3000,
                "course_ids" => [],
                "eligibility" => $snapshot,
            ],
        ];
        $f->f->groups->create($group, new CourseGroupDefinitionV2($d));
        $review = $f->f->groups->review($group, "Fictional combined requirements");
        $version = $f->f->groups->publish($group, $review["review_token"])["operation_id"];
        $degree = $f->f->definition;
        $degree["groups"] = [["group_id" => $group->value, "version_id" => $version]];
        $degree["min_credits_milli"] = 3000;
        $degree["min_resident_milli"] = 0;
        $row = $f->f->degrees->view($f->f->degree);
        $f->f->degrees->save($f->f->degree, $row["revision"], new AuditRequirementsV3($degree));
        $f->version = new EntityId($f->f->publishDegree()["operation_id"]);
        $f->assign();
        $state = function () use ($f, $s): array {
            $hashes = [];
            $tables = [
                "sis_history_events",
                "sis_history_streams",
                "sis_history_operations",
                "sis_audit",
                "sis_requirement_adjustments",
                "sis_student_requirements",
                "sis_academic_credits",
            ];
            foreach ($tables as $table) {
                $hashes[$table] = $f->f->digest($table);
            }
            $hashes["finance"] = hash("sha256", json_encode($s->financialEvents(), JSON_THROW_ON_ERROR));
            return $hashes;
        };
        $service = $this->service($f);
        $before = $state();
        $incomplete = $service->preview($f->student, $f->assignment);
        self::assertSame("infeasible", $incomplete["outcome"]);
        self::assertNull($incomplete['groups'][0]['coverage']);
        self::assertSame($before, $state());
        $approvals = $this->adjustments($f);
        $review = $approvals->reviewGrant(
            $f->student,
            $f->assignment,
            [
                "kind" => "substitution",
                "course_id" => $required["course_id"],
                "replacement_course_id" => $replacement["course_id"],
                "replacement_version_id" => $replacement["version_id"],
            ],
            "Fictional registrar alternative",
        );
        $approvals->commit($f->student, $f->assignment, $review["review_token"]);
        $before = $state();
        $result = $service->preview($f->student, $f->assignment);
        self::assertSame("feasible", $result["outcome"]);
        self::assertCount(1, $result["groups"][0]["placements"]);
        $p = $result["groups"][0]["placements"][0];
        self::assertSame($replacement["course_id"], $p["course_id"]);
        self::assertSame($required["course_id"], $p["target_course_id"]);
        self::assertSame(3000, $p["credits_milli"]);
        self::assertTrue($p["via_substitution"]);
        $contributions = [$named->value => 3000, $dynamic->value => 3000];
        ksort($contributions, SORT_STRING);
        self::assertSame($contributions, $p["rule_credits_milli"]);
        $coverage = $result['groups'][0]['coverage'];
        self::assertSame(3000, $coverage['applied_credits_milli']);
        self::assertSame(1, $coverage['applied_courses']);
        self::assertSame([$named->value, $dynamic->value], array_keys($coverage['rules']));
        self::assertSame(3000, $coverage['rules'][$named->value]['applied_credits_milli']);
        self::assertSame(3000, $coverage['rules'][$dynamic->value]['applied_credits_milli']);
        self::assertSame(1, $coverage['rules'][$named->value]['covered_courses']);
        self::assertSame([$replacement["course_id"]], $result["groups"][0]["rules"][1]["course_ids"]);
        self::assertSame(
            [$replacement["course_id"]],
            $result["groups"][0]["gaps"]["rules"][1]["eligible_course_ids"],
        );
        self::assertSame($result, $service->preview($f->student, $f->assignment));
        self::assertSame($before, $state());
        $revoke = $approvals->reviewRevoke(
            $f->student,
            $f->assignment,
            new EntityId($review["adjustment"]["adjustment_id"]),
            "Fictional registrar revocation",
        );
        $approvals->commit($f->student, $f->assignment, $revoke["review_token"]);
        $before = $state();
        self::assertSame("infeasible", $service->preview($f->student, $f->assignment)["outcome"]);
        self::assertSame($before, $state());
    }

    public function testReplacementPreferenceRestrictsBothNamedAndSavedRuleChoicesWithoutGrantingEligibility(): void
    {
        $f = $this->institution();
        $this->work($f, 3);
        $s = $f->f->sis;
        $required = $f->f->groupDefinition["courses"][0];
        $replacement = $f->f->groupDefinition["courses"][3];
        $rules = new CourseRuleService(
            new SqlCourseRuleRepository($s->sql),
            new PublishedCourseReader($f->f->history),
            $s->access,
            $s->transactions,
            $s->audit,
            $s->clock,
        );
        $rule = $rules->save(
            null,
            null,
            "DA.ALT",
            "Fictional alternative rule",
            [
                "condition" => "AND",
                "rules" => [
                    [
                        "id" => "course_id",
                        "operator" => "equal",
                        "value" => $replacement["course_id"],
                    ],
                ],
            ],
        );
        $groups = [];
        foreach (
            ["Fictional named target", "Fictional rule target"]
            as $i => $name
        ) {
            $id = EntityId::generate();
            $d = CourseGroupDefinitionV2::blank($name)->definition;
            $d["min_credits_milli"] = 3000;
            $d["courses"] = $i === 0 ? [$required] : [];
            $d["rules"] = [
                [
                    "id" => EntityId::generate()->value,
                    "mode" => $i === 0 ? "all" : "credits",
                    "minimum_courses" => $i === 0 ? 1 : 0,
                    "course_ids" => $i === 0 ? [$required["course_id"]] : [],
                ] +
                ($i === 0
                    ? []
                    : [
                        "minimum_credits_milli" => 3000,
                        "eligibility" => $rule,
                    ]),
            ];
            $f->f->groups->create($id, new CourseGroupDefinitionV2($d));
            $r = $f->f->groups->review($id, "Fictional placement comparison.");
            $groups[] = [
                "group_id" => $id->value,
                "version_id" => $f->f->groups->publish($id, $r["review_token"])[
                    "operation_id"
                ],
            ];
        }
        $row = $f->f->degrees->view($f->f->degree);
        $d = $row["definition"];
        $d["groups"] = $groups;
        $d["policies"]["group_reuse"] = "multiple_groups";
        $f->f->degrees->save(
            $f->f->degree,
            $row["revision"],
            new AuditRequirementsV3($d),
        );
        $f->version = new EntityId($f->f->publishDegree()["operation_id"]);
        $f->assign();
        $approvals = $this->adjustments($f);
        $source = $approvals->reviewGrant(
            $f->student,
            $f->assignment,
            [
                "kind" => "substitution",
                "course_id" => $required["course_id"],
                "replacement_course_id" => $replacement["course_id"],
                "replacement_version_id" => $replacement["version_id"],
            ],
            "Fictional substitute approved.",
        );
        $approvals->commit(
            $f->student,
            $f->assignment,
            $source["review_token"],
        );
        $service = $this->service($f);
        self::assertSame(
            "feasible",
            $service->preview($f->student, $f->assignment)["outcome"],
        );
        $academic = $f->f->digest("sis_academic_credits");
        $finance = $s->financialEvents();
        $review = $approvals->reviewGrant(
            $f->student,
            $f->assignment,
            [
                "kind" => "placement",
                "course_id" => $replacement["course_id"],
                "group_id" => $groups[0]["group_id"],
                "substitution_adjustment_id" =>
                    $source["adjustment"]["adjustment_id"],
            ],
            "Fictional reservation for the named target.",
        );
        $approvals->commit(
            $f->student,
            $f->assignment,
            $review["review_token"],
        );
        $events = $f->f->digest("sis_history_events");
        $result = $service->preview($f->student, $f->assignment);
        self::assertSame("infeasible", $result["outcome"]);
        self::assertSame(
            [],
            array_merge(...array_column($result["groups"], "placements")),
        );
        self::assertSame($events, $f->f->digest("sis_history_events"));
        $revoke = $approvals->reviewRevoke(
            $f->student,
            $f->assignment,
            new EntityId($source["adjustment"]["adjustment_id"]),
            "Fictional revoked substitute.",
        );
        $approvals->commit(
            $f->student,
            $f->assignment,
            $revoke["review_token"],
        );
        $result = $service->preview($f->student, $f->assignment);
        self::assertSame("infeasible", $result["outcome"]);
        $revoke = $approvals->reviewRevoke(
            $f->student,
            $f->assignment,
            new EntityId($review["adjustment"]["adjustment_id"]),
            "Fictional released preference.",
        );
        $approvals->commit(
            $f->student,
            $f->assignment,
            $revoke["review_token"],
        );
        self::assertSame(
            "infeasible",
            $service->preview($f->student, $f->assignment)["outcome"],
        );
        // Releasing the preference cannot restore the separate substitution approval.
        self::assertSame($academic, $f->f->digest("sis_academic_credits"));
        self::assertSame($finance, $s->financialEvents());
    }
    public function testIndividualPublicationApprovalsCoexistExpireAndRevokeWithoutChangingAcademicFacts(): void
    {
        $f = $this->institution();
        $s = $f->f->sis;
        $original = $f->f->groupDefinition["courses"][0];
        $course = new EntityId($original["course_id"]);
        $pub = $f->f->catalog->publications();
        $s->sql->update(
            "sis_courses",
            ["title" => "Fictional accepted later title", "credits_milli" => 4000],
            ["id" => $course->value],
        );
        $r = $pub->review($course, "Fictional later course");
        $later = $pub->publish($course, $r["review_token"])["operation_id"];
        $f->f->groupDefinition["courses"][0]["version_id"] = $later;
        $this->work($f, 0);
        $f->f->groupDefinition["courses"][0] = $original;
        $group = EntityId::generate();
        $d = CourseGroupDefinitionV2::blank("Fictional version exception")->definition;
        $d["min_credits_milli"] = 3000;
        $d["courses"] = [$original];
        $d["rules"] = [
            [
                "id" => EntityId::generate()->value,
                "mode" => "all",
                "minimum_courses" => 1,
                "course_ids" => [$course->value],
            ],
        ];
        $f->f->groups->create($group, new CourseGroupDefinitionV2($d));
        $review = $f->f->groups->review($group, "Fictional strict curriculum");
        $gv = $f->f->groups->publish($group, $review["review_token"])["operation_id"];
        $dd = $f->f->definition;
        $dd["groups"] = [["group_id" => $group->value, "version_id" => $gv]];
        $row = $f->f->degrees->view($f->f->degree);
        $f->f->degrees->save($f->f->degree, $row["revision"], new AuditRequirementsV3($dd));
        $f->version = new EntityId($f->f->publishDegree()["operation_id"]);
        $f->assign();
        $service = $this->service($f);
        $unresolved = $service->preview($f->student, $f->assignment);
        self::assertSame("needs_review", $unresolved["outcome"]);
        self::assertContains("course_version_differs", $unresolved["issues"]);
        $academic = $f->f->digest("sis_academic_credits");
        $finance = $s->financialEvents();
        $approvals = $this->adjustments($f);
        $definition = ["kind" => "course_version", "course_id" => $course->value, "version_id" => $later];
        $review = $approvals->reviewGrant(
            $f->student,
            $f->assignment,
            $definition,
            "Fictional registrar acceptance",
        );
        $receipt = $approvals->commit($f->student, $f->assignment, $review["review_token"]);
        $result = $service->preview($f->student, $f->assignment);
        self::assertSame("feasible", $result["outcome"]);
        self::assertNotContains("course_version_differs", $result["issues"]);
        $p = $result["groups"][0]["placements"][0];
        self::assertTrue($p["via_substitution"]);
        self::assertSame(4000, $p["credits_milli"]);
        self::assertSame("Fictional accepted later title", $p["course_title"]);
        self::assertNotSame($p["course_title"], $p["target_title"]);
        $s->sql->update("sis_courses", ["title" => "Fictional third publication"], ["id" => $course->value]);
        $r = $pub->review($course, "Fictional third course");
        $third = $pub->publish($course, $r["review_token"])["operation_id"];
        $extra = $approvals->reviewGrant(
            $f->student,
            $f->assignment,
            ["kind" => "course_version", "course_id" => $course->value, "version_id" => $third],
            "Fictional second allowance",
        );
        $approvals->commit($f->student, $f->assignment, $extra["review_token"]);
        self::assertCount(
            2,
            $approvals->view($f->student, $f->assignment)["effective_minimums"]["accepted_course_versions"][
                $course->value
            ],
        );
        $revoke = $approvals->reviewRevoke(
            $f->student,
            $f->assignment,
            new EntityId($review["adjustment"]["adjustment_id"]),
            "Fictional revoke first allowance",
        );
        $approvals->commit($f->student, $f->assignment, $revoke["review_token"]);
        $unresolved = $service->preview($f->student, $f->assignment);
        self::assertSame("needs_review", $unresolved["outcome"]);
        self::assertContains("course_version_differs", $unresolved["issues"]);
        $s->clock->time = $s->clock->time->modify("+21 minutes");
        self::assertSame($receipt, $approvals->commit($f->student, $f->assignment, $review["review_token"]));
        $unresolved = $service->preview($f->student, $f->assignment);
        self::assertSame("needs_review", $unresolved["outcome"]);
        self::assertContains("course_version_differs", $unresolved["issues"]);
        self::assertSame($academic, $f->f->digest("sis_academic_credits"));
        self::assertSame($finance, $s->financialEvents());
        $expired = $approvals->reviewGrant(
            $f->student,
            $f->assignment,
            $definition,
            "Fictional expired new allowance",
        );
        $before = $f->f->digest("sis_history_events");
        $s->clock->time = $s->clock->time->modify("+21 minutes");
        try {
            $approvals->commit($f->student, $f->assignment, $expired["review_token"]);
            self::fail("Expired review accepted.");
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertSame($before, $f->f->digest("sis_history_events"));
        }
    }

    public function testUnchangedGradingRepublicationSupportsAGroupFloorWithoutChangingAwards(): void
    {
        $f = $this->institution();
        $s = $f->f->sis;
        $firstScale = $f->f->gradingScales()->resolve();
        $id = EntityId::generate();
        $course = $f->f->groupDefinition['courses'][0];
        $d = CourseGroupDefinitionV2::blank('Fictional retained grade floor')->definition;
        $d['min_credits_milli'] = 3000;
        $d['min_course_grade_points_milli'] = 2000;
        $d['courses'] = [$course];
        $d['rules'] = [
            [
                'id' => EntityId::generate()->value,
                'mode' => 'all',
                'minimum_courses' => 1,
                'course_ids' => [$course['course_id']],
            ],
        ];
        $f->f->groups->create($id, new CourseGroupDefinitionV2($d));
        $review = $f->f->groups->review($id, 'Fictional grade floor.');
        $version = $f->f->groups->publish($id, $review['review_token'])['operation_id'];
        $row = $f->f->degrees->view($f->f->degree);
        $definition = $row['definition'];
        $definition['groups'] = [['group_id' => $id->value, 'version_id' => $version]];
        $f->f->degrees->save($f->f->degree, $row['revision'], new AuditRequirementsV3($definition));
        $f->version = new EntityId($f->f->publishDegree()['operation_id']);
        $f->assign();
        $s->gradeScale($firstScale['definition']['grades']);
        $this->work($f, 0);
        $events = $f->f->digest('sis_history_events');
        $credits = $f->f->digest('sis_academic_credits');
        $result = $this->service($f)->preview($f->student, $f->assignment);
        self::assertSame('feasible', $result['outcome']);
        self::assertSame(3000, $result['groups'][0]['placements'][0]['credits_milli']);
        self::assertTrue($result['records'][0]['grading_republication_verified']);
        self::assertSame('candidate', $result['groups'][0]['course_review'][0]['attempts'][0]['status']);
        self::assertTrue($result['groups'][0]['course_review'][0]['attempts'][0]['selected']);
        self::assertSame('A', $result['records'][0]['retained_grade']['code']);
        self::assertSame($events, $f->f->digest('sis_history_events'));
        self::assertSame($credits, $f->f->digest('sis_academic_credits'));
    }

    public function testGroupGpaMinimumUsesRecordedGradesAndAnApprovedReductionWithoutAcademicWrites(): void
    {
        $f = $this->institution();
        $s = $f->f->sis;
        $s->gradeScale([
            [
                "code" => "A",
                "min_score_milli" => 90000,
                "max_score_milli" => 100000,
                "points_milli" => 4000,
                "passes" => true,
                "counts_gpa" => true,
            ],
            [
                "code" => "C",
                "min_score_milli" => 70000,
                "max_score_milli" => 89999,
                "points_milli" => 2000,
                "passes" => true,
                "counts_gpa" => true,
            ],
        ]);
        $id = EntityId::generate();
        $courses = array_slice($f->f->groupDefinition['courses'], 0, 2);
        $d = CourseGroupDefinitionV2::blank('Fictional major courses')->definition;
        $d['requirement_type'] = 'courses';
        $d['min_courses'] = 2;
        $d['min_gpa_milli'] = 2500;
        $d['courses'] = $courses;
        $d['rules'] = [
            [
                'id' => EntityId::generate()->value,
                'mode' => 'all',
                'minimum_courses' => 2,
                'course_ids' => array_column($courses, 'course_id'),
            ],
        ];
        $f->f->groups->create($id, new CourseGroupDefinitionV2($d));
        $review = $f->f->groups->review($id, 'Fictional group GPA minimum.');
        $version = $f->f->groups->publish($id, $review['review_token'])['operation_id'];
        $row = $f->f->degrees->view($f->f->degree);
        $definition = $row['definition'];
        $definition['groups'] = [['group_id' => $id->value, 'version_id' => $version]];
        $f->f->degrees->save($f->f->degree, $row['revision'], new AuditRequirementsV3($definition));
        $f->version = new EntityId($f->f->publishDegree()['operation_id']);
        $f->assign();
        $this->work($f, 0, grade: 'C');
        $this->work($f, 1, grade: 'C');
        $events = $f->f->digest('sis_history_events');
        $credits = $f->f->digest('sis_academic_credits');
        $result = $this->service($f)->preview($f->student, $f->assignment);
        self::assertSame('infeasible', $result['outcome']);
        $average = $result['groups'][0]['average_gpa'];
        self::assertSame(['below_minimum', 2000, 2500, 2000], [
            $average['status'], $average['gpa_milli'], $average['required_milli'], $average['best_possible_milli'],
        ]);
        self::assertSame([], $result['groups'][0]['placements']);
        $this->grant($f, [
            'kind' => 'minimum',
            'group_id' => $id->value,
            'minimum' => 'min_gpa_milli',
            'required_milli' => 2000,
        ]);
        $result = $this->service($f)->preview($f->student, $f->assignment);
        self::assertSame('feasible', $result['outcome']);
        $average = $result['groups'][0]['average_gpa'];
        self::assertSame(['satisfied', 2000, 2500, true], [
            $average['status'], $average['required_milli'], $average['published_milli'], $average['adjusted'],
        ]);
        self::assertCount(2, $result['groups'][0]['placements']);
        self::assertSame($credits, $f->f->digest('sis_academic_credits'));
        self::assertNotSame($events, $f->f->digest('sis_history_events'), 'Only the attributed exception is recorded.');
    }

    /** Publish one current group and select it as the student's only degree group. */
    private function publishCurrentGroup(StudentRequirementsFixture $f, array $definition): EntityId
    {
        $id = EntityId::generate();
        $f->f->groups->create($id, new CourseGroupDefinitionV2($definition));
        $review = $f->f->groups->review($id, 'Fictional current group rule.');
        $version = $f->f->groups->publish($id, $review['review_token'])['operation_id'];
        $row = $f->f->degrees->view($f->f->degree);
        $degree = $row['definition'];
        $degree['groups'] = [['group_id' => $id->value, 'version_id' => $version]];
        $f->f->degrees->save($f->f->degree, $row['revision'], new AuditRequirementsV3($degree));
        $f->version = new EntityId($f->f->publishDegree()['operation_id']);
        $f->assign();
        return $id;
    }

    public function testPassFailLimitUsesRecordedGradeDefinitionsAndAnApprovedRaiseWithoutAcademicWrites(): void
    {
        $f = $this->institution();
        $f->f->sis->gradeScale([
            [
                "code" => "A",
                "min_score_milli" => 90000,
                "max_score_milli" => 100000,
                "points_milli" => 4000,
                "passes" => true,
                "counts_gpa" => true,
            ],
            [
                "code" => "P",
                "min_score_milli" => null,
                "max_score_milli" => null,
                "points_milli" => 0,
                "passes" => true,
                "counts_gpa" => false,
            ],
        ]);
        $courses = array_slice($f->f->groupDefinition['courses'], 0, 3);
        $d = CourseGroupDefinitionV2::blank('Fictional major credits')->definition;
        $d['min_credits_milli'] = 6000;
        $d['max_pass_fail_credits_milli'] = 0;
        $d['courses'] = $courses;
        $d['rules'] = [[
            'id' => EntityId::generate()->value,
            'mode' => 'pool',
            'minimum_courses' => 0,
            'course_ids' => array_column($courses, 'course_id'),
        ]];
        $id = $this->publishCurrentGroup($f, $d);
        $this->work($f, 0, grade: 'P');
        $this->work($f, 1, grade: 'P');
        $this->work($f, 2, grade: 'A');
        $events = $f->f->digest('sis_history_events');
        $credits = $f->f->digest('sis_academic_credits');
        $result = $this->service($f)->preview($f->student, $f->assignment);
        self::assertSame('infeasible', $result['outcome']);
        $limits = $result['groups'][0]['credit_limits'];
        self::assertSame(['limited', 0, 6000], [
            $limits['status'], $limits['pass_fail']['limit_milli'], $limits['pass_fail']['eligible_milli'],
        ]);
        self::assertSame(3000, $result['groups'][0]['gaps']['credit_upper_bound_milli']);
        self::assertSame($events, $f->f->digest('sis_history_events'));
        $this->grant($f, [
            'kind' => 'minimum',
            'group_id' => $id->value,
            'minimum' => 'max_pass_fail_credits_milli',
            'required_milli' => 3000,
        ]);
        $result = $this->service($f)->preview($f->student, $f->assignment);
        self::assertSame('feasible', $result['outcome']);
        $entry = $result['groups'][0]['credit_limits']['pass_fail'];
        self::assertSame([3000, 0, true], [$entry['limit_milli'], $entry['published_milli'], $entry['adjusted']]);
        self::assertSame(6000, $result['groups'][0]['credit_limits']['counted_credits_milli']);
        self::assertSame($credits, $f->f->digest('sis_academic_credits'));
        // A published limit can only be raised: lowering it is refused before anything is recorded.
        $after = $f->f->digest('sis_history_events');
        try {
            $this->grant($f, [
                'kind' => 'minimum',
                'group_id' => $id->value,
                'minimum' => 'max_pass_fail_credits_milli',
                'required_milli' => 0,
            ]);
            self::fail('A credit limit was lowered by an exception.');
        } catch (\InvalidArgumentException) {
            self::assertSame($after, $f->f->digest('sis_history_events'));
        }
    }

    public function testRequiredSequenceUsesRecordedTermsAndAnApprovedWaiverWithoutAcademicWrites(): void
    {
        $f = $this->institution();
        $courses = array_slice($f->f->groupDefinition['courses'], 0, 2);
        $sequence = EntityId::generate()->value;
        $d = CourseGroupDefinitionV2::blank('Fictional ordered courses')->definition;
        $d['requirement_type'] = 'courses';
        $d['min_courses'] = 2;
        $d['courses'] = $courses;
        $d['rules'] = [[
            'id' => EntityId::generate()->value,
            'mode' => 'all',
            'minimum_courses' => 2,
            'course_ids' => array_column($courses, 'course_id'),
        ]];
        $d['sequences'] = [[
            'id' => $sequence,
            'first_course_id' => $courses[0]['course_id'],
            'then_course_id' => $courses[1]['course_id'],
            'same_term' => false,
        ]];
        $id = $this->publishCurrentGroup($f, $d);
        // Both sections run in the same recorded term, which this sequence does not allow.
        $this->work($f, 0);
        [, , $second] = $this->work($f, 1);
        $credits = $f->f->digest('sis_academic_credits');
        $result = $this->service($f)->preview($f->student, $f->assignment);
        self::assertSame('infeasible', $result['outcome']);
        self::assertSame('not_followed', $result['groups'][0]['sequences'][0]['status']);
        $records = array_column($result['records'], null, 'id');
        self::assertContains('sequence_not_followed', $records[$second->value]['statuses']);
        $choices = $this->adjustments($f)->view($f->student, $f->assignment)['targets'];
        $target = array_values(array_filter(
            $choices,
            static fn(array $t): bool => $t['minimum'] === 'sequence:' . $sequence,
        ))[0];
        self::assertSame([1000, false], [$target['original_milli'], $target['sequence']['same_term']]);
        $this->grant($f, [
            'kind' => 'minimum',
            'group_id' => $id->value,
            'minimum' => 'sequence:' . $sequence,
            'required_milli' => 0,
        ]);
        $result = $this->service($f)->preview($f->student, $f->assignment);
        self::assertSame('feasible', $result['outcome']);
        self::assertSame('waived', $result['groups'][0]['sequences'][0]['status']);
        self::assertCount(2, $result['groups'][0]['placements']);
        self::assertSame($credits, $f->f->digest('sis_academic_credits'));
    }

    private function institution(): StudentRequirementsFixture
    {
        $f = new StudentRequirementsFixture();
        $f->f->sis->gradeScale([
            [
                "code" => "A",
                "min_score_milli" => 90000,
                "max_score_milli" => 100000,
                "points_milli" => 4000,
                "passes" => true,
                "counts_gpa" => true,
            ],
        ]);
        $f->assign();
        return $f;
    }
    private function work(
        StudentRequirementsFixture $f,
        int $index,
        bool $graded = true,
        ?string $code = null,
        ?string $grade = null,
    ): array
    {
        $s = $f->f->sis;
        $course = $f->f->groupDefinition["courses"][$index];
        $section = new Section(
            EntityId::generate(),
            new EntityId($course["course_id"]),
            $s->term,
            $s->access->actor,
            $code ?? "FICTIONAL." . $index,
            20,
            true,
            true,
            new Money(0, "USD"),
        );
        $s->registration->addSection($section);
        $bindings = $f->f->catalog->bindings();
        $review = $bindings->review(
            $section->id,
            new EntityId($course["version_id"]),
            "Fictional retained offering.",
        );
        $bindings->commit($section->id, $review["review_token"]);
        $enrollment = $s->service->register($f->student, $section->id)->id;
        if ($graded) {
            $ledger = $s->academicCredits();
            $items = $ledger->choices($f->student, $section->id, $enrollment)["items"];
            if ($grade !== null) {
                $items = array_values(array_filter($items, static fn(array $item): bool => $item["code"] === $grade));
            }
            $choice = new EntityId($items[0]["id"]);
            $review = $ledger->review($f->student, $section->id, $enrollment, $choice, 0);
            $ledger->commit($f->student, $section->id, $review["review_token"]);
        }
        return [
            $section,
            $enrollment,
            new EntityId($s->sql->one("sis_academic_credits", ["source_id" => $enrollment->value])["id"]),
        ];
    }
    private function grant(StudentRequirementsFixture $f, array $definition): array
    {
        $s = $this->adjustments($f);
        $r = $s->reviewGrant($f->student, $f->assignment, $definition, "Fictional registrar exception.");
        return $s->commit($f->student, $f->assignment, $r["review_token"]);
    }
    public function testReviewedSupportingAttemptFeedsTheSharedPlacementAndCanBeClearedOrRevokedWithoutAcademicWrites(): void
    {
        $f = $this->institution();
        $s = $f->f->sis;
        [, , $first] = $this->work($f, 0);
        [, , $second] = $this->work($f, 0, code: 'FICTIONAL.RETAKE');
        foreach ([1, 2, 4] as $index) {
            $this->work($f, $index);
        }
        $course = $f->f->groupDefinition['courses'][0]['course_id'];
        $service = $this->adjustments($f);
        $academics = $s->sql->rows('sis_academic_credits');
        $finance = $s->financialEvents();
        $events = $s->sql->rows('sis_history_events');
        $choices = $service->placementWork($f->student, $f->assignment, new EntityId($course));
        self::assertSame([$first->value, $second->value], array_column($choices['items'], 'id'));
        $definition = ['kind' => 'placement', 'course_id' => $course, 'group_id' => $f->f->group->value];
        $review = $service->reviewGrant($f->student, $f->assignment, $definition + ['work_id' => $second->value],
            'Fictional registrar selection of supporting evidence.');
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        self::assertSame(2, $review['adjustment']['definition']['work_version']);
        self::assertSame($choices['items'][1]['label'], $review['adjustment']['definition']['work_label']);
        $receipt = $service->commit($f->student, $f->assignment, $review['review_token']);
        $result = $this->service($f)->preview($f->student, $f->assignment);
        self::assertSame('feasible', $result['outcome']);
        $placement = array_values(array_filter($result['groups'][0]['placements'],
            static fn(array $p): bool => $p['course_id'] === $course))[0];
        self::assertSame([[$second->value]], $placement['work_options']);
        self::assertStringContainsString($choices['items'][1]['label'],
            $service->history($f->student, $f->assignment)['items'][0]['subject_label']);
        // A normal group preference deliberately removes only the individual evidence restriction.
        $clear = $service->reviewGrant($f->student, $f->assignment, $definition, 'Fictional return to any eligible attempt.');
        $service->commit($f->student, $f->assignment, $clear['review_token']);
        $result = $this->service($f)->preview($f->student, $f->assignment);
        $placement = array_values(array_filter($result['groups'][0]['placements'],
            static fn(array $p): bool => $p['course_id'] === $course))[0];
        self::assertEqualsCanonicalizing([[$first->value], [$second->value]], $placement['work_options']);
        $revoke = $service->reviewRevoke($f->student, $f->assignment,
            new EntityId($clear['adjustment']['adjustment_id']), 'Fictional removal of group preference.');
        $service->commit($f->student, $f->assignment, $revoke['review_token']);
        $events = $s->sql->rows('sis_history_events');
        $s->clock->time = $s->clock->time->modify('+2 days');
        self::assertSame($receipt, $service->commit($f->student, $f->assignment, $review['review_token']));
        self::assertSame([], $service->view($f->student, $f->assignment)['effective_minimums']['placements']);
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        self::assertSame($academics, $s->sql->rows('sis_academic_credits'));
        self::assertSame($finance, $s->financialEvents());
    }

    public function testAttemptReviewRejectsUnverifiedForeignOrChangedWorkAndRollsBackItsReceipt(): void
    {
        $f = $this->institution();
        $s = $f->f->sis;
        [$section, $enrollment, $credit] = $this->work($f, 0, false);
        $service = $this->adjustments($f);
        $definition = ['kind' => 'placement', 'course_id' => $section->courseId->value,
            'group_id' => $f->f->group->value];
        self::assertSame(['items' => []], $service->placementWork($f->student, $f->assignment, $section->courseId));
        foreach ([$credit->value, EntityId::generate()->value] as $invalid) {
            try {
                $service->reviewGrant($f->student, $f->assignment, $definition + ['work_id' => $invalid], 'Fictional reason.');
                self::fail('Unavailable coursework was approved.');
            } catch (\InvalidArgumentException) {
                self::assertSame([], $s->sql->rows('sis_requirement_adjustments'));
            }
        }
        $ledger = $s->academicCredits();
        $grade = new EntityId($ledger->choices($f->student, $section->id, $enrollment)['items'][0]['id']);
        $posted = $ledger->review($f->student, $section->id, $enrollment, $grade, 0);
        $ledger->commit($f->student, $section->id, $posted['review_token']);
        $review = $service->reviewGrant($f->student, $f->assignment,
            $definition + ['work_id' => $credit->value], 'Fictional approved selection.');
        $date = $s->academicDates()->review($f->student, $section->id, $enrollment,
            '2026-08-09', 1, 'Fictional completion evidence.');
        $s->academicDates()->commit($f->student, $section->id, $date['review_token']);
        $events = $s->sql->rows('sis_history_events');
        $receipts = $s->sql->rows('sis_history_operations');
        try {
            $service->commit($f->student, $f->assignment, $review['review_token']);
            self::fail('Changed supporting evidence committed.');
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertSame($events, $s->sql->rows('sis_history_events'));
            self::assertSame($receipts, $s->sql->rows('sis_history_operations'));
            self::assertSame([], $s->sql->rows('sis_requirement_adjustments'));
        }
    }
    public function testRetainedRequirementsAndVerifiedWorkProduceAReadOnlyCompleteGroupPlacement(): void
    {
        $f = $this->institution();
        foreach ([0, 1, 2, 4] as $index) {
            $this->work($f, $index);
        }
        $s = $f->f->sis;
        $before = $s->sql->rows("sis_history_events");
        $receipts = $s->sql->rows("sis_history_operations");
        $result = $this->service($f)->preview($f->student, $f->assignment);
        self::assertSame("review", $result["status"]);
        self::assertSame("feasible", $result["outcome"]);
        self::assertSame($f->version->value, $result["context"]["requirements_version_id"]);
        self::assertCount(4, $result["groups"][0]["placements"]);
        self::assertSame(12000, array_sum(array_column($result["groups"][0]["placements"], "credits_milli")));
        self::assertFalse($result["groups"][0]["gaps"]["has_shortfall"]);
        self::assertSame($before, $s->sql->rows("sis_history_events"));
        self::assertSame($receipts, $s->sql->rows("sis_history_operations"));
        self::assertArrayNotHasKey("references", $result);
        self::assertArrayNotHasKey("actor_id", $result);
    }
    public function testCompetingRetainedGroupsExplainTheSharedShortageWithoutWritingOrAssigningWork(): void
    {
        $f = $this->institution();
        $s = $f->f->sis;
        $other = EntityId::generate();
        $definition = $f->f->groupDefinition;
        $definition["name"] = "Fictional professional foundations";
        $f->f->groups->create($other, new CourseGroupDefinition($definition));
        $review = $f->f->groups->review($other, "Fictional shared course-group approval.");
        $publication = $f->f->groups->publish($other, $review["review_token"]);
        $f->f->definition["groups"][] = ["group_id" => $other->value, "version_id" => $publication["operation_id"]];
        $f->f->degrees->save(
            $f->f->degree,
            $f->f->degrees->view($f->f->degree)["revision"],
            new AuditRequirementsV3($f->f->definition),
        );
        $f->version = new EntityId($f->f->publishDegree()["operation_id"]);
        $f->assign();
        foreach ([0, 1, 2, 4] as $index) {
            $this->work($f, $index);
        }
        $events = $s->sql->rows("sis_history_events");
        $receipts = $s->sql->rows("sis_history_operations");
        $finance = $s->financialEvents();
        $r = $this->service($f)->preview($f->student, $f->assignment);
        self::assertSame("infeasible", $r["outcome"]);
        self::assertSame(12000, $r["competition"]["conflicts"][0]["credit_shortfall_milli"]);
        self::assertSame(2, $r["competition"]["conflicts"][0]["course_shortfall"]);
        foreach ($r["groups"] as $group) {
            self::assertFalse($group["gaps"]["has_shortfall"]);
            self::assertSame([], $group["placements"]);
        }
        self::assertSame($events, $s->sql->rows("sis_history_events"));
        self::assertSame($receipts, $s->sql->rows("sis_history_operations"));
        self::assertSame($finance, $s->financialEvents());
        $f->f->definition["policies"]["group_reuse"] = "multiple_groups";
        $f->f->degrees->save(
            $f->f->degree,
            $f->f->degrees->view($f->f->degree)["revision"],
            new AuditRequirementsV3($f->f->definition),
        );
        $f->version = new EntityId($f->f->publishDegree()["operation_id"]);
        $f->assign();
        $r = $this->service($f)->preview($f->student, $f->assignment);
        self::assertSame("feasible", $r["outcome"]);
        self::assertNull($r["competition"]);
        self::assertCount(4, $r["groups"][0]["placements"]);
        self::assertCount(4, $r["groups"][1]["placements"]);
        $academic = $s->sql->rows("sis_academic_credits");
        $finance = $s->financialEvents();
        $approvals = $this->adjustments($f);
        $course = $f->f->groupDefinition["courses"][0]["course_id"];
        $review = $approvals->reviewGrant($f->student, $f->assignment,
            ["kind" => "placement", "course_id" => $course, "group_id" => $f->f->group->value],
            "Fictional registrar placement preference.");
        $approvals->commit($f->student, $f->assignment, $review["review_token"]);
        $r = $this->service($f)->preview($f->student, $f->assignment);
        self::assertSame("infeasible", $r["outcome"]);
        self::assertContains("placement_restricted", array_merge(...array_column($r["records"], "statuses")));
        foreach ($r["groups"] as $group) self::assertSame([], $group["placements"]);
        self::assertSame($academic, $s->sql->rows("sis_academic_credits"));
        self::assertSame($finance, $s->financialEvents());
        $revoke = $approvals->reviewRevoke($f->student, $f->assignment,
            new EntityId($review["adjustment"]["adjustment_id"]), "Fictional restore normal sharing.");
        $approvals->commit($f->student, $f->assignment, $revoke["review_token"]);
        self::assertSame("feasible", $this->service($f)->preview($f->student, $f->assignment)["outcome"]);

    }
    public function testWaiverDoesNotCreateCreditsAndSeparateApprovedMinimumReductionChangesPlacement(): void
    {
        $f = $this->institution();
        foreach ([1, 2, 4] as $index) {
            $this->work($f, $index);
        }
        $service = $this->service($f);
        self::assertSame("infeasible", $service->preview($f->student, $f->assignment)["outcome"]);
        $this->grant($f, [
            "kind" => "waiver",
            "course_id" => $f->f->groupDefinition["courses"][0]["course_id"],
        ]);
        self::assertSame("infeasible", $service->preview($f->student, $f->assignment)["outcome"]);
        $this->grant($f, [
            "kind" => "minimum",
            "group_id" => $f->f->group->value,
            "minimum" => "min_credits_milli",
            "required_milli" => 9000,
        ]);
        $result = $service->preview($f->student, $f->assignment);
        self::assertSame("feasible", $result["outcome"]);
        self::assertCount(3, $result["groups"][0]["placements"]);
        self::assertSame(9000, $result["groups"][0]["required_credits_milli"]);
        self::assertSame(1, count($result["groups"][0]["waived_courses"]));
    }
    public function testUngradedWorkIsExplainedAndNoSpeculativePartialPlacementIsReturned(): void
    {
        $f = $this->institution();
        $this->work($f, 0, false);
        $result = $this->service($f)->preview($f->student, $f->assignment);
        self::assertSame("infeasible", $result["outcome"]);
        self::assertContains("in_progress", $result["records"][0]["statuses"]);
        self::assertSame([], $result["groups"][0]["placements"]);
        self::assertTrue($result["groups"][0]["gaps"]["has_shortfall"]);
        self::assertSame(12000, $result["groups"][0]["gaps"]["credit_shortfall_milli"]);
        self::assertSame([], $result["groups"][0]["gaps"]["eligible_target_ids"]);
    }
    public function testNewCatalogPublicationsDoNotReplaceTheSelectedGroupCourseReferences(): void
    {
        $f = $this->institution();
        foreach ([0, 1, 2, 4] as $index) {
            $this->work($f, $index);
        }
        $s = $f->f->sis;
        $course = new EntityId($f->f->groupDefinition["courses"][0]["course_id"]);
        $s->sql->update("sis_courses", ["title" => "Changed today"], ["id" => $course->value]);
        $review = $f->f->catalog->publications()->review($course, "Fictional future catalog revision.");
        $f->f->catalog->publications()->publish($course, $review["review_token"]);
        $result = $this->service($f)->preview($f->student, $f->assignment);
        self::assertSame("feasible", $result["outcome"]);
        self::assertStringNotContainsString("Changed today", json_encode($result, JSON_THROW_ON_ERROR));
    }
    public function testSharedReplayAndSearchLimitsProduceDistinctControlledResults(): void
    {
        $f = $this->institution();
        foreach ([0, 1, 2, 4] as $index) {
            $this->work($f, $index);
        }
        self::assertSame(
            ["status" => "limited"],
            $this->service($f)->preview($f->student, $f->assignment, new HistoryReadBudget(maximumPages: 2)),
        );
        $result = $this->service($f, steps: 1)->preview($f->student, $f->assignment);
        self::assertSame("undetermined", $result["outcome"]);
        self::assertSame([], $result["groups"][0]["placements"]);
    }
    public function testMissingProjectionAndDamagedApprovalHistoryCannotBecomePartialPlacement(): void
    {
        foreach (["projection", "approval"] as $kind) {
            $f = $this->institution();
            [, , $credit] = $this->work($f, 0);
            $s = $f->f->sis;
            if ($kind === "projection") {
                $s->sql->execute("DELETE FROM sis_academic_credits WHERE id = ?", [$credit->value]);
            } else {
                $this->grant($f, [
                    "kind" => "waiver",
                    "course_id" => $f->f->groupDefinition["courses"][0]["course_id"],
                ]);
                $head = $s->sql->one("sis_history_streams", [
                    "stream_type" => "student_requirement_adjustments",
                    "aggregate_id" => $f->assignment->value,
                ]);
                $s->sql->update(
                    "sis_history_events",
                    ["event_hash" => str_repeat("0", 64)],
                    ["stream_id" => $head["id"]],
                );
            }
            self::assertSame(
                ["status" => "inconsistent"],
                $this->service($f)->preview($f->student, $f->assignment),
            );
        }
    }
    public function testEarlyRemovedWorkNeverAppearsInPlacementOrCounts(): void
    {
        $f = $this->institution();
        [$section, $enrollment, $credit] = $this->work($f, 0, false);
        $s = $f->f->sis;
        $r = $s->drops->review($f->student, $section->id);
        $s->drops->commit(
            $f->student,
            $section->id,
            new EntityId($r["enrollment_id"]),
            $r["version"],
            new EntityId($r["operation_id"]),
            $r["revision"],
            $r["effective_on"],
        );
        $result = $this->service($f)->preview($f->student, $f->assignment);
        self::assertSame(0, $result["current_record_count"]);
        self::assertSame([], $result["records"]);
        self::assertStringNotContainsString($credit->value, json_encode($result, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString($enrollment->value, json_encode($result, JSON_THROW_ON_ERROR));
    }
    public function testOwnerOfficeAndPursuitScopeAreVerifiedAndRevokedAccessCannotReturnAResult(): void
    {
        $f = $this->institution();
        $s = $f->f->sis;
        $s->access->staff = false;
        self::assertSame("review", $this->service($f)->preview($f->student, $f->assignment)["status"]);
        $s->access->actor = $s->user();
        $s->access->grants = ["sis:student:read"];
        try {
            $this->service($f)->preview($f->student, EntityId::generate());
            self::fail("Foreign pursuit accepted.");
        } catch (RecordNotFoundException) {
            self::assertTrue(true);
        }
        $repository = new class ($s) implements AcademicInputRepository {
            public function selected(\Domain\Shared\ValueObject\EntityId $credit): ?array
            {
                throw new \LogicException('This fixture supplies only a whole-student inventory.');
            }

            public function __construct(private \SisFixture $s) {}
            public function inventory(EntityId $student): AcademicInputInventory
            {
                $inventory = new SqlAcademicInputRepository($this->s->sql)->inventory($student);
                $this->s->access->grants = [];
                return $inventory;
            }
        };
        $this->expectException(AccessDeniedException::class);
        $this->service($f, $repository)->preview($f->student, $f->assignment);
    }
    public function testMissingSelectionIsSetupGuidanceInsteadOfAnEmptyCompletedAudit(): void
    {
        $f = new StudentRequirementsFixture();
        self::assertSame(
            ["status" => "needs_selection"],
            $this->service($f)->preview($f->student, $f->assignment),
        );
    }
    public function testApprovedAlternativeIsVerifiedAndPlacedWithoutConsumingItsOriginalTargetTwice(): void
    {
        $f = $this->institution();
        foreach ([0, 1, 2, 3] as $index) {
            $this->work($f, $index);
        }
        $service = $this->service($f);
        self::assertSame("infeasible", $service->preview($f->student, $f->assignment)["outcome"]);
        $required = $f->f->groupDefinition["courses"][4];
        $replacement = $f->f->groupDefinition["courses"][3];
        $this->grant($f, ["kind" => "substitution", "course_id" => $required["course_id"],
            "replacement_course_id" => $replacement["course_id"], "replacement_version_id" => $replacement["version_id"]]);
        $before = $f->f->sis->sql->rows("sis_history_events");
        $result = $service->preview($f->student, $f->assignment);
        self::assertSame("feasible", $result["outcome"]);
        self::assertCount(4, $result["groups"][0]["placements"]);
        $alternative = array_values(array_filter($result["groups"][0]["placements"], fn($p) => $p["via_substitution"]));
        self::assertCount(1, $alternative);
        self::assertSame($replacement["course_id"], $alternative[0]["course_id"]);
        self::assertSame($required["course_id"], $alternative[0]["target_course_id"]);
        self::assertSame($before, $f->f->sis->sql->rows("sis_history_events"));
    }

    private function rulePlacementFixture(bool $unknown = false): array
    {
        $f = $this->institution();
        $s = $f->f->sis;
        $rules = new CourseRuleService(
            new SqlCourseRuleRepository($s->sql),
            new PublishedCourseReader($f->f->history),
            $s->access,
            $s->transactions,
            $s->audit,
            $s->clock,
        );
        $ids = array_column(array_slice($f->f->groupDefinition["courses"], 0, 2), "course_id");
        $snapshot = $rules->save(null, null, "DA.PLACEMENT", "Fictional placement eligibility", [
            "condition" => "AND",
            "rules" => [
                $unknown
                    ? ["id" => "course_level_number", "operator" => "greater", "value" => 200]
                    : ["id" => "course_id", "operator" => "in", "value" => $ids],
            ],
        ]);
        $groups = [];
        foreach (["Rule electives", "Rule breadth"] as $name) {
            $id = EntityId::generate();
            $d = CourseGroupDefinitionV2::blank($name)->definition;
            $d["min_credits_milli"] = 3000;
            $d["rules"] = [
                [
                    "id" => EntityId::generate()->value,
                    "mode" => "credits",
                    "minimum_courses" => 0,
                    "minimum_credits_milli" => 3000,
                    "course_ids" => [],
                    "eligibility" => $snapshot,
                ],
            ];
            $f->f->groups->create($id, new CourseGroupDefinitionV2($d));
            $review = $f->f->groups->review($id, "Fictional rule placement curriculum.");
            $version = $f->f->groups->publish($id, $review["review_token"])["operation_id"];
            $groups[] = ["group_id" => $id->value, "version_id" => $version, "rule_id" => $d["rules"][0]["id"]];
        }
        $row = $f->f->degrees->view($f->f->degree);
        $d = $row["definition"];
        $d["groups"] = array_map(
            static fn(array $g): array => array_intersect_key($g, array_flip(["group_id", "version_id"])),
            $groups,
        );
        $d["policies"]["group_reuse"] = "multiple_groups";
        $f->f->definition = $d;
        $f->f->degrees->save($f->f->degree, $row["revision"], new AuditRequirementsV3($d));
        $f->version = new EntityId($f->f->publishDegree()["operation_id"]);
        $f->assign();
        return [$f, $groups, $snapshot, $rules];
    }
    private function rulePlacementRequest(StudentRequirementsFixture $f, array $group, int $index = 0): array
    {
        $course = $f->f->groupDefinition["courses"][$index];
        return [
            "kind" => "placement",
            "course_id" => $course["course_id"],
            "rule_course_version_id" => $course["version_id"],
            "group_id" => $group["group_id"],
        ];
    }
    private function placementSnapshot(StudentRequirementsFixture $f): array
    {
        $rows = [];
        foreach (
            [
                "sis_history_events",
                "sis_history_streams",
                "sis_history_operations",
                "sis_requirement_adjustments",
                "sis_academic_credits",
                "sis_student_accounts",
                "sis_audit",
            ]
            as $table
        ) {
            $rows[$table] = $f->f->sis->sql->rows($table);
        }
        return $rows;
    }
    public function testRuleOnlyCourseFinderAndApprovalRetainExactOriginalRuleAndCoursePublications(): void
    {
        [$f, $groups, $snapshot, $rules] = $this->rulePlacementFixture();
        $a = $this->adjustments($f);
        $course = $f->f->groupDefinition["courses"][0];
        $before = $this->placementSnapshot($f);
        $choices = $a->placementGroups(
            $f->student,
            $f->assignment,
            new EntityId($course["course_id"]),
            new EntityId($course["version_id"]),
        );
        self::assertCount(2, $choices["placement_groups"]);
        self::assertSame("DA.PLACEMENT", $choices["placement_groups"][0]["rules"][0]["code"]);
        self::assertSame([], $a->view($f->student, $f->assignment)["placement_courses"]);
        $review = $a->reviewGrant(
            $f->student,
            $f->assignment,
            $this->rulePlacementRequest($f, $groups[0]),
            "Fictional rule-course placement.",
        );
        self::assertSame([$groups[0]["rule_id"]], $review["adjustment"]["definition"]["rule_ids"]);
        self::assertSame($groups[0]["version_id"], $review["adjustment"]["definition"]["group_version_id"]);
        self::assertSame($before, $this->placementSnapshot($f));
        $receipt = $a->commit($f->student, $f->assignment, $review["review_token"]);
        $rules->save(new EntityId($snapshot["rule_id"]), 1, $snapshot["code"], "Changed current authoring rule", [
            "condition" => "AND",
            "rules" => [["id" => "course_id", "operator" => "not_in", "value" => [$course["course_id"]]]],
        ]);
        $choices = $a->placementGroups(
            $f->student,
            $f->assignment,
            new EntityId($course["course_id"]),
            new EntityId($course["version_id"]),
        );
        self::assertCount(2, $choices["placement_groups"]);
        self::assertSame(1, $choices["placement_groups"][0]["rules"][0]["revision"]);
        $view = $a->view($f->student, $f->assignment);
        self::assertSame(
            $groups[0]["group_id"],
            $view["effective_minimums"]["placements"][$course["course_id"]]["group_id"],
        );
        self::assertStringContainsString(
            "MATH.101",
            $a->history($f->student, $f->assignment)["items"][0]["subject_label"],
        );
        $revoke = $a->reviewRevoke(
            $f->student,
            $f->assignment,
            new EntityId($review["adjustment"]["adjustment_id"]),
            "Fictional rule preference revocation.",
        );
        $a->commit($f->student, $f->assignment, $revoke["review_token"]);
        $before = $this->placementSnapshot($f);
        self::assertSame($receipt, $a->commit($f->student, $f->assignment, $review["review_token"]));
        self::assertSame([], $a->view($f->student, $f->assignment)["effective_minimums"]["placements"]);
        self::assertSame($before, $this->placementSnapshot($f));
    }
    public function testRuleCoursePreferenceRestrictsGroupChoicesWithoutCreatingEarnedWorkOrBypassingGrades(): void
    {
        [$f, $groups] = $this->rulePlacementFixture();
        $this->work($f, 0);
        self::assertSame("feasible", $this->service($f)->preview($f->student, $f->assignment)["outcome"]);
        $credits = $f->f->sis->sql->rows("sis_academic_credits");
        $finance = $f->f->sis->financialEvents();
        $this->grant($f, $this->rulePlacementRequest($f, $groups[0]));
        self::assertSame($credits, $f->f->sis->sql->rows("sis_academic_credits"));
        self::assertSame($finance, $f->f->sis->financialEvents());
        self::assertSame("infeasible", $this->service($f)->preview($f->student, $f->assignment)["outcome"]);
        [$section, $enrollment] = $this->work($f, 1, false);
        self::assertSame("infeasible", $this->service($f)->preview($f->student, $f->assignment)["outcome"]);
        $ledger = $f->f->sis->academicCredits();
        $grade = new EntityId($ledger->choices($f->student, $section->id, $enrollment)["items"][0]["id"]);
        $review = $ledger->review($f->student, $section->id, $enrollment, $grade, 0);
        $ledger->commit($f->student, $section->id, $review["review_token"]);
        $before = $this->placementSnapshot($f);
        $result = $this->service($f)->preview($f->student, $f->assignment);
        self::assertSame("feasible", $result["outcome"]);
        foreach ($result["groups"] as $group) {
            foreach ($group["placements"] as $placed) {
                if ($placed["course_id"] === $f->f->groupDefinition["courses"][0]["course_id"]) {
                    self::assertSame($groups[0]["group_id"], $group["id"]);
                }
            }
        }
        self::assertSame($before, $this->placementSnapshot($f));
    }
    public function testUnknownClassificationsAndNonmatchingRuleCoursesAreNotPlacementChoices(): void
    {
        foreach ([true, false] as $unknown) {
            [$f, $groups] = $this->rulePlacementFixture($unknown);
            $a = $this->adjustments($f);
            $index = $unknown ? 0 : 4;
            $course = $f->f->groupDefinition["courses"][$index];
            $before = $this->placementSnapshot($f);
            self::assertSame(
                [],
                $a->placementGroups(
                    $f->student,
                    $f->assignment,
                    new EntityId($course["course_id"]),
                    new EntityId($course["version_id"]),
                )["placement_groups"],
            );
            try {
                $a->reviewGrant(
                    $f->student,
                    $f->assignment,
                    $this->rulePlacementRequest($f, $groups[0], $index),
                    "Fictional unmatched request.",
                );
                self::fail("Unmatched rule-course preference accepted.");
            } catch (\InvalidArgumentException) {
                self::assertSame($before, $this->placementSnapshot($f));
            }
        }
    }
    public function testRulePlacementReferencesCannotBeInjectedAndPendingReviewsExpireOrBecomeStale(): void
    {
        [$f, $groups] = $this->rulePlacementFixture();
        $a = $this->adjustments($f);
        $request = $this->rulePlacementRequest($f, $groups[0]);
        foreach (
            [
                $request + ["rule_ids" => [$groups[0]["rule_id"]]],
                $request + ["group_version_id" => $groups[0]["version_id"]],
                array_replace($request, ["group_id" => EntityId::generate()->value]),
                array_replace($request, ["rule_course_version_id" => EntityId::generate()->value]),
            ]
            as $invalid
        ) {
            $before = $this->placementSnapshot($f);
            try {
                $a->reviewGrant($f->student, $f->assignment, $invalid, "Fictional invalid placement.");
                self::fail("Injected placement reference accepted.");
            } catch (\InvalidArgumentException | RecordNotFoundException) {
                self::assertSame($before, $this->placementSnapshot($f));
            }
        }
        $pending = $a->reviewGrant($f->student, $f->assignment, $request, "Fictional expiring placement.");
        $f->f->sis->clock->time = $f->f->sis->clock->time->modify("+21 minutes");
        $before = $this->placementSnapshot($f);
        try {
            $a->commit($f->student, $f->assignment, $pending["review_token"]);
            self::fail("Expired preference accepted.");
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertSame($before, $this->placementSnapshot($f));
        }
        $pending = $a->reviewGrant($f->student, $f->assignment, $request, "Fictional stale degree placement.");
        $f->f->definition["name"] = "Fictional later degree requirements";
        $row = $f->f->degrees->view($f->f->degree);
        $f->f->degrees->save($f->f->degree, $row["revision"], new AuditRequirementsV3($f->f->definition));
        $f->version = new EntityId($f->f->publishDegree()["operation_id"]);
        $f->assign();
        $before = $this->placementSnapshot($f);
        try {
            $a->commit($f->student, $f->assignment, $pending["review_token"]);
            self::fail("Changed degree accepted a pending preference.");
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertSame($before, $this->placementSnapshot($f));
        }
    }

    public function testReplayedRulePlacementMustProveItsDeclaredMatchingCards(): void
    {
        [$f, $groups] = $this->rulePlacementFixture();
        $a = $this->adjustments($f);
        $review = $a->reviewGrant(
            $f->student,
            $f->assignment,
            $this->rulePlacementRequest($f, $groups[0]),
            "Fictional source proof.",
        );
        $payload = $review["adjustment"];
        $payload["definition"]["rule_ids"] = [EntityId::generate()->value];
        $operation = new EntityId($payload["adjustment_id"]);
        $stream = new \Domain\Shared\EventSourcing\StreamReference(
            new \Domain\DegreeAudit\ValueObject\RequirementAdjustmentsId($f->assignment->value),
            "student_requirement_adjustments",
        );
        $event = \Domain\DegreeAudit\Event\RequirementAdjustmentWasGranted::occur($stream->aggregateId, $payload, [
            "__aggregate_type" => "student_requirement_adjustments",
            "schema_version" => 2,
        ])->withPlayhead(1);
        $f->f->sis->transactions->run(function () use ($f, $payload, $operation, $stream, $event): void {
            $f->f->history->append(
                $stream,
                $operation,
                0,
                new \Domain\Shared\EventSourcing\EventContext(
                    $f->f->sis->access->actor,
                    $f->f->sis->clock->now(),
                    $operation,
                    reason: "Fictional invalid journal evidence for corruption check.",
                ),
                [$event],
            );
            new SqlRequirementAdjustmentRepository($f->f->sis->sql)->grant($f->assignment, $payload);
        });
        $this->expectException(\Domain\Shared\EventSourcing\CorruptHistoryException::class);
        $a->view($f->student, $f->assignment);
    }
    public function testRulePlacementFinderKeepsIndependentApprovalAuthority(): void
    {
        [$f] = $this->rulePlacementFixture();
        $s = $f->f->sis;
        $course = $f->f->groupDefinition["courses"][0];
        $s->access->staff = false;
        foreach ([["sis:student:read"], ["sis:degree-audit:adjust"]] as $grants) {
            $s->access->grants = $grants;
            try {
                $this->adjustments($f)->placementGroups(
                    $f->student,
                    $f->assignment,
                    new EntityId($course["course_id"]),
                    new EntityId($course["version_id"]),
                );
                self::fail("Incomplete authority opened a placement approval picker.");
            } catch (AccessDeniedException) {
                self::assertTrue(true);
            }
        }
    }


    public function testRetainedGroupWindowRespondsToReasonedCompletionCorrectionsAndIgnoresLaterDrafts(): void
    {
        $f = $this->institution();
        $s = $f->f->sis;
        [$section, $enrollment] = $this->work($f, 0);
        $group = EntityId::generate();
        $d = CourseGroupDefinitionV2::blank("Fictional recent institutional work")->definition;
        $d["min_credits_milli"] = 3000;
        $d["courses"] = [$f->f->groupDefinition["courses"][0]];
        $d["rules"] = [
            [
                "id" => EntityId::generate()->value,
                "mode" => "all",
                "minimum_courses" => 1,
                "course_ids" => [$d["courses"][0]["course_id"]],
            ],
        ];
        $d["work_eligibility"] = [
            "credit_origin" => "institutional",
            "completed_from" => "2026-08-08",
            "completed_through" => "2026-08-10",
        ];
        $f->f->groups->create($group, new CourseGroupDefinitionV2($d));
        $review = $f->f->groups->review($group, "Fictional completion-window approval.");
        $version = $f->f->groups->publish($group, $review["review_token"])["operation_id"];
        $degree = $f->f->definition;
        $degree["min_credits_milli"] = 3000;
        $degree["min_resident_milli"] = 0;
        $degree["groups"] = [["group_id" => $group->value, "version_id" => $version]];
        $row = $f->f->degrees->view($f->f->degree);
        $f->f->degrees->save($f->f->degree, $row["revision"], new AuditRequirementsV3($degree));
        $f->version = new EntityId($f->f->publishDegree()["operation_id"]);
        $f->assign();
        require_once dirname(__DIR__) . "/Support/DegreeProgressFixture.php";
        $progress = \DegreeProgressFixture::service(
            $s,
            $f->f->history,
            $f->service,
            $f->f->catalog->fixture->cipher,
        );
        $before = $s->sql->rows("sis_history_events");
        $missing = $this->service($f)->preview($f->student, $f->assignment);
        self::assertSame("needs_review", $missing["outcome"]);
        self::assertContains("completion_date_unknown", $missing["issues"]);
        $owner = new \Domain\Portal\ValueObject\StudentDegreeProgress(
            $progress->preview($f->student, $f->assignment),
        )->describe();
        self::assertSame(["completion_date_unknown"], $owner["allocation"]["eligibility_issues"]);
        self::assertEquals(
            $d["work_eligibility"],
            $owner["allocation"]["groups"][0]["work_eligibility"],
        );
        self::assertSame([], $missing["groups"][0]["placements"]);
        self::assertSame($before, $s->sql->rows("sis_history_events"));
        $dates = $s->academicDates();
        $review = $dates->review(
            $f->student,
            $section->id,
            $enrollment,
            "2026-08-09",
            1,
            "Fictional actual completion evidence.",
        );
        $dates->commit($f->student, $section->id, $review["review_token"]);
        $before = $s->sql->rows("sis_history_events");
        $within = $this->service($f)->preview($f->student, $f->assignment);
        self::assertSame("feasible", $within["outcome"]);
        self::assertEquals($d["work_eligibility"], $within["groups"][0]["work_eligibility"]);
        self::assertSame($before, $s->sql->rows("sis_history_events"));
        $d["work_eligibility"]["credit_origin"] = "transfer";
        $f->f->groups->save($group, 0, new CourseGroupDefinitionV2($d));
        $review = $f->f->groups->review($group, "Fictional later source restriction.");
        $f->f->groups->publish($group, $review["review_token"]);
        self::assertSame($within, $this->service($f)->preview($f->student, $f->assignment));
        $review = $dates->review(
            $f->student,
            $section->id,
            $enrollment,
            "2026-08-07",
            2,
            "Fictional correction to actual completion.",
        );
        $dates->commit($f->student, $section->id, $review["review_token"]);
        $outside = $this->service($f)->preview($f->student, $f->assignment);
        self::assertSame("infeasible", $outside["outcome"]);
        self::assertTrue($outside["groups"][0]["gaps"]["has_shortfall"]);
        self::assertSame([], $outside["groups"][0]["placements"]);
    }
}
