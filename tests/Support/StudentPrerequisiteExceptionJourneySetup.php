<?php

declare(strict_types=1);

namespace Tests\Support;

use Codefy\Framework\Support\Password;
use Domain\Catalog\ValueObject\PrerequisiteGroups;
use Domain\Person\Person;
use Domain\Registration\Section;
use Infrastructure\Persistence\Repository\SqlCatalogWorkflowRepository;
use Domain\Catalog\Course;
use Domain\Registration\ValueObject\DropWindows;
use Domain\Shared\ValueObject\EntityId;
use SisFixture;

/** Canonical fictional accounts and published requirements; student outcomes use actual HTTP commands. */
final class StudentPrerequisiteExceptionJourneySetup
{
    public static function references(SisFixture $sis, bool $equivalentCredit = false): array
    {
        require_once __DIR__ . '/OfferingCreditFixture.php';
        $offering = new OfferingCreditFixture($sis, fee: 10000);
        $required = new Course(EntityId::generate(), 'MATH.BASE', 'Fictional foundations', 3000);
        $sis->registration->addCourse($required);
        $prior = null;
        if ($equivalentCredit) {
            $prior = $sis->section(fee: 0, faculty: $sis->access->actor);
            new SqlCatalogWorkflowRepository($sis->sql)->savePrerequisiteGroups(
                $offering->section->courseId,
                new PrerequisiteGroups(
                    [[$required->id->value]],
                    minimumGradePointsMilli: [0],
                    creditOrigin: 'institutional',
                    equivalents: [$required->id->value => [$prior->courseId->value]]
                )
            );
        } else {
            $sis->registration->addPrerequisite($offering->section->courseId, $required->id);
        }
        $sis->gradeScale([
            ['code' => 'P', 'min_score_milli' => 0, 'max_score_milli' => 100000,
                'points_milli' => 0, 'passes' => true, 'counts_gpa' => false],
            ['code' => 'W', 'min_score_milli' => null, 'max_score_milli' => null,
                'points_milli' => 0, 'passes' => false, 'counts_gpa' => false],
        ]);
        $sis->publishDropPolicy($sis->term, -1, new DropWindows([['through' => null, 'grade_code' => 'W']]));
        $offering->bind();
        $offering->select($offering->publish());
        return ['section' => $offering->section->id->value, 'prior_section' => $prior];
    }

    public static function owner(SisFixture $sis): Person
    {
        return self::account($sis, 'Browser Student', 'student');
    }

    public static function create(SisFixture $sis, EntityId $student, ?Section $prior = null): array
    {
        if ($prior !== null) {
            $sis->access->actor = $prior->facultyUserId;
            $enrollment = $sis->service->register($student, $prior->id, true);
            $grade = new EntityId($sis->gradeCatalog()->byCode('P', $student)['id']);
            $credits = $sis->academicCredits();
            $review = $credits->review($student, $prior->id, $enrollment->id, $grade, 0);
            $credits->commit($student, $prior->id, $review['review_token']);
        }
        $officer = self::account($sis, 'Exception Registrar', 'registrar');
        $sis->access->actor = $officer->ownerUserId;
        StudentJourneyStaffSetup::grant($sis, [
            'admin:dashboard', 'sis:student:read', 'sis:registration:prerequisite-exception',
            'sis:registration:manage',
        ]);
        return [
            'checked_authority' => true,
            'exception_pursuit' => $sis->workPursuits()->activePursuit($student)->value,
        ];
    }

    private static function account(SisFixture $sis, string $surname, string $key): Person
    {
        return $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            $surname,
            'exceptions.' . $key . '@example.invalid',
            'except_' . $key,
            Password::hash('Fictional prerequisite exception journey password only.')
        );
    }
}
