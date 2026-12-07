<?php

declare(strict_types=1);

namespace Tests\Support;

use Codefy\Framework\Support\Password;
use Domain\Catalog\Course;
use Domain\Person\Person;
use Domain\Registration\ValueObject\DropWindows;
use Domain\Shared\ValueObject\EntityId;
use SisFixture;

/** Canonical fictional accounts and published references; observations/outcomes use actual HTTP commands. */
final class StudentPrerequisiteDraftJourneySetup
{
    public static function references(SisFixture $sis): array
    {
        require_once __DIR__ . '/OfferingCreditFixture.php';
        $offering = new OfferingCreditFixture($sis, fee: 10000);
        $sis->gradeScale([
            ['code' => 'P', 'min_score_milli' => 0, 'max_score_milli' => 100000,
                'points_milli' => 0, 'passes' => true, 'counts_gpa' => false],
            ['code' => 'W', 'min_score_milli' => null, 'max_score_milli' => null,
                'points_milli' => 0, 'passes' => false, 'counts_gpa' => false],
        ]);
        $sis->publishDropPolicy($sis->term, -1, new DropWindows([['through' => null, 'grade_code' => 'W']]));
        $references = [];
        foreach (['A', 'B', 'C'] as $code) {
            $course = new Course(EntityId::generate(), 'PRE.' . $code, 'Fictional prerequisite ' . $code, 3000);
            $sis->registration->addCourse($course);
            $references['prereq_' . strtolower($code)] = $course->id->value;
        }
        $version = $offering->bind();
        $offering->select($offering->publish());
        return ['section' => $offering->section->id->value,
            'prereq_course' => $offering->section->courseId->value,
            'prereq_initial_version' => $version->value] + $references;
    }

    public static function owner(SisFixture $sis): Person
    {
        return self::account($sis, 'Browser Student', 'student');
    }

    public static function create(SisFixture $sis): array
    {
        $officer = self::account($sis, 'Prerequisite Registrar', 'registrar');
        $sis->access->actor = $officer->ownerUserId;
        StudentJourneyStaffSetup::grant($sis, [
            'admin:dashboard', 'sis:student:read', 'sis:catalog:manage', 'sis:registration:manage',
        ]);
        return ['checked_authority' => true];
    }

    private static function account(SisFixture $sis, string $surname, string $key): Person
    {
        return $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            $surname,
            'prereq.' . $key . '@example.invalid',
            'prereq_' . $key,
            Password::hash('Fictional prerequisite draft journey password only.')
        );
    }
}
