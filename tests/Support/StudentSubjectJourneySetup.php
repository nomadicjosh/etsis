<?php

declare(strict_types=1);

namespace Tests\Support;

use Codefy\Framework\Support\Password;
use Domain\Catalog\Service\SubjectService;
use Domain\Person\Person;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlCatalogRevisionRepository;
use Infrastructure\Persistence\Repository\SqlSubjectRepository;
use SisFixture;

/** Canonical fictional people and retained references; journey outcomes use actual HTTP commands. */
final class StudentSubjectJourneySetup
{
    public static function references(SisFixture $sis): array
    {
        require_once __DIR__ . '/OfferingCreditFixture.php';
        $offering = new OfferingCreditFixture($sis, fee: 10000);
        $subjects = new SubjectService(
            new SqlSubjectRepository($sis->sql),
            new SqlCatalogRevisionRepository($sis->sql),
            $sis->access,
            $sis->transactions,
            $sis->audit
        );
        $subject = $subjects->save(null, 'MATH', 'Fictional mathematics', true, null);
        $subjects->assign(
            $offering->section->courseId,
            new EntityId($subject['id']),
            $subjects->course($offering->section->courseId)['revision']
        );
        $version = $offering->bind();
        $offering->select($offering->publish());
        return [
            'section' => $offering->section->id->value,
            'subject_id' => $subject['id'],
            'subject_course' => $offering->section->courseId->value,
            'subject_version' => $version->value,
        ];
    }

    public static function owner(SisFixture $sis): Person
    {
        return self::account($sis, 'Browser Student', 'student');
    }

    public static function create(SisFixture $sis): array
    {
        $officer = self::account($sis, 'Subject Registrar', 'registrar');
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
            'subjects.' . $key . '@example.invalid',
            'subjects_' . $key,
            Password::hash('Fictional subject journey password only.')
        );
    }
}
