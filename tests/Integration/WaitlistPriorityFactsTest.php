<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\DegreeAudit\Service\AcademicCalculationService;
use Domain\DegreeAudit\Service\AcademicInputService;
use Domain\DegreeAudit\Service\AcademicPolicyEvaluator;
use Domain\DegreeAudit\Service\WaitlistPriorityFactsReader;
use Domain\Finance\ValueObject\Money;
use Domain\Registration\Section;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlAcademicInputRepository;
use Infrastructure\Persistence\Repository\SqlStudentRecordRepository;
use PHPUnit\Framework\TestCase;
use StudentRequirementsFixture;

/** The priority facts reader uses the verified program, academic record and degree audit; it writes nothing. */
final class WaitlistPriorityFactsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . "/Support/StudentRequirementsFixture.php";
        require_once dirname(__DIR__) . "/Support/DegreeProgressFixture.php";
    }

    private function institution(): StudentRequirementsFixture
    {
        $f = new StudentRequirementsFixture();
        $f->f->sis->gradeScale([
            ["code" => "A", "min_score_milli" => 90000, "max_score_milli" => 100000, "points_milli" => 4000,
                "passes" => true, "counts_gpa" => true],
            ["code" => "F", "min_score_milli" => 0, "max_score_milli" => 89999, "points_milli" => 0,
                "passes" => false, "counts_gpa" => true],
        ]);
        $f->assign();
        return $f;
    }

    private function reader(StudentRequirementsFixture $f): WaitlistPriorityFactsReader
    {
        $s = $f->f->sis;
        $students = new SqlStudentRecordRepository($s->sql);
        $inputs = new AcademicInputService(
            new \Domain\DegreeAudit\Service\AcademicInputVerifier(
                new SqlAcademicInputRepository($s->sql),
                $s->academicCredits(),
                $s->transferCredits(),
                $s->enrollmentLedger(),
                $s->importedCredits(),
            ),
            $students,
            $f->service,
            $s->transactions,
            $s->workPursuits(),
        );
        return new WaitlistPriorityFactsReader(
            $s->admissions,
            $s->primaryProgramLedger(),
            new AcademicCalculationService(
                $inputs,
                $f->service,
                new AcademicPolicyEvaluator(),
                new \Domain\DegreeAudit\Service\RetainedAttemptReader(
                    new \Domain\Registration\Service\RetainedSectionReader($f->f->history),
                ),
                $students,
                $s->transactions,
                new \Domain\DegreeAudit\Service\GradingRepublicationVerifier(
                    new \Domain\Gradebook\Service\RetainedGradingReader($f->f->history),
                ),
            ),
            \DegreeProgressFixture::service($s, $f->f->history, $f->service, $f->f->catalog->fixture->cipher),
            $students,
        );
    }

    /** Complete one group course with an A through the real registration and grading writers. */
    private function complete(StudentRequirementsFixture $f, int $index): void
    {
        $s = $f->f->sis;
        $c = $f->f->groupDefinition["courses"][$index];
        $section = new Section(
            EntityId::generate(),
            new EntityId($c["course_id"]),
            $s->term,
            $s->access->actor,
            "FICTIONAL." . $index,
            20,
            true,
            true,
            new Money(0, "USD"),
        );
        $s->registration->addSection($section);
        $bindings = $f->f->catalog->bindings();
        $review = $bindings->review($section->id, new EntityId($c["version_id"]), "Fictional retained offering.");
        $bindings->commit($section->id, $review["review_token"]);
        $enrollment = $s->service->register($f->student, $section->id)->id;
        $choices = array_column(
            $s->academicCredits()->choices($f->student, $section->id, $enrollment)["items"],
            "id",
            "code",
        );
        $review = $s->academicCredits()->review($f->student, $section->id, $enrollment, new EntityId($choices["A"]), 0);
        $s->academicCredits()->commit($f->student, $section->id, $review["review_token"]);
    }

    public function testFactsComeFromThePrimaryProgramRecordAndAuditWithoutWriting(): void
    {
        $f = $this->institution();
        $s = $f->f->sis;
        $required = new EntityId($f->f->groupDefinition["courses"][0]["course_id"]);
        $chosen = new EntityId($f->f->groupDefinition["courses"][2]["course_id"]);
        $reader = $this->reader($f);
        $events = $s->sql->rows("sis_history_events");
        $all = ["program_id", "earned_credits_milli", "needed_for_degree"];
        $before = $reader->assess($f->student, $required, $all);
        self::assertSame($s->program->value, $before["program_id"]);
        self::assertSame(0, $before["earned_credits_milli"]);
        self::assertTrue($before["needed_for_degree"]);
        self::assertSame($f->version->value, $before["degree_requirements_version_id"]);
        // A choose-one course is not individually required.
        self::assertFalse($reader->assess($f->student, $chosen, ["needed_for_degree"])["needed_for_degree"]);
        self::assertSame(["program_id"], array_keys($reader->assess($f->student, $required, ["program_id"])));
        self::assertSame($events, $s->sql->rows("sis_history_events"));
        $this->complete($f, 0);
        $after = $reader->assess($f->student, $required, $all);
        self::assertSame(3000, $after["earned_credits_milli"]);
        self::assertFalse($after["needed_for_degree"]);
        $labels = $reader->programLabels([$s->program->value, EntityId::generate()->value]);
        self::assertSame([$s->program->value], array_keys($labels));
        // The read runs under the caller's authority: no student access, no facts.
        $s->access->actor = EntityId::generate();
        $s->access->staff = false;
        $s->access->grants = ["sis:registration:waitlist", "sis:registration:manage"];
        $this->expectException(AccessDeniedException::class);
        $reader->assess($f->student, $required, ["earned_credits_milli"]);
    }
}
