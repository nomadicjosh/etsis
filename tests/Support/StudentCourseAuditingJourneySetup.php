<?php

declare(strict_types=1);

namespace Tests\Support;

use Codefy\Framework\Support\Password;
use Domain\Person\Person;
use Domain\Registration\Service\CourseAuditingPolicyService;
use Domain\Registration\ValueObject\CourseAuditing;
use Domain\Registration\ValueObject\DropWindows;
use Domain\Registration\ValueObject\OfferingCeuChoice;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlCatalogRevisionRepository;
use SisFixture;

/** Canonical fictional accounts and published references; audit enrollments use actual HTTP. */
final class StudentCourseAuditingJourneySetup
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
        $policy = new CourseAuditingPolicyService(
            new SqlCatalogRevisionRepository($sis->sql),
            $sis->access,
            $sis->transactions,
            $sis->audit
        );
        $policy->save($offering->section->id, new CourseAuditing(2500, true), $policy->current(
            $offering->section->id
        )['revision']);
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
        $officer = self::account($sis, 'Audit Registrar', 'registrar');
        $sis->access->actor = $officer->ownerUserId;
        StudentJourneyStaffSetup::grant($sis, [
            'admin:dashboard', 'sis:student:read', 'sis:catalog:manage', 'sis:gradebook:manage',
            'sis:academic:ceus:amend', 'sis:gradebook:closed', 'sis:registration:manage',
            'sis:registration:reinstate', 'sis:gradebook:certify',
        ]);
        return ['checked_authority' => true];
    }

    private static function account(SisFixture $sis, string $surname, string $key): Person
    {
        return $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            $surname,
            'auditing.' . $key . '@example.invalid',
            'auditing_' . $key,
            Password::hash('Fictional auditing journey password only.')
        );
    }
}
