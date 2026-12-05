<?php

declare(strict_types=1);

namespace Tests\Support;

use Codefy\Framework\Support\Password;
use Domain\Person\Person;
use Domain\Registration\ValueObject\DropWindows;
use Domain\Registration\ValueObject\OfferingCeuChoice;
use Domain\Shared\ValueObject\EntityId;
use SisFixture;

/** Published fictional offering and canonical accounts; student awards and seat decisions use actual HTTP. */
final class StudentCeuJourneySetup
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
        $offering->editor->continuingEducation(
            'courses',
            $offering->section->courseId,
            new OfferingCeuChoice('fixed', 1250),
            $offering->editor->continuingEducationSettings('courses', $offering->section->courseId)['revision']
        );
        $sis->publishDropPolicy($sis->term, -1, new DropWindows([['through' => null, 'grade_code' => 'W']]));
        $offering->bind();
        $offering->select($offering->publish());
        return ['section' => $offering->section->id->value];
    }

    public static function owner(SisFixture $sis): Person
    {
        return self::account($sis, 'Browser Student', 'student');
    }

    public static function create(SisFixture $sis): array
    {
        $officer = self::account($sis, 'CEU Registrar', 'registrar');
        $sis->access->actor = $officer->ownerUserId;
        StudentJourneyStaffSetup::grant($sis, [
            'admin:dashboard', 'sis:student:read', 'sis:academic:ceus:amend', 'sis:gradebook:closed',
            'sis:registration:manage', 'sis:registration:reinstate',
        ]);
        return ['checked_authority' => true];
    }

    private static function account(SisFixture $sis, string $surname, string $key): Person
    {
        return $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            $surname,
            'ceus.' . $key . '@example.invalid',
            'ceus_' . $key,
            Password::hash('Fictional continuing education password only.'),
        );
    }
}
