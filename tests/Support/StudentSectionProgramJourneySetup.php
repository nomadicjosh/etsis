<?php

declare(strict_types=1);

namespace Tests\Support;

use Codefy\Framework\Support\Password;
use Domain\Catalog\Enum\ClassificationKind;
use Domain\Catalog\Service\ClassificationService;
use Domain\Person\Person;
use Domain\Registration\Service\SectionClassificationService;
use Domain\Registration\ValueObject\DropWindows;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlCatalogRevisionRepository;
use Infrastructure\Persistence\Repository\SqlClassificationRepository;
use Infrastructure\Persistence\Repository\SqlSectionClassificationRepository;
use SisFixture;

/** Canonical fictional accounts and retained program/campus references; outcomes use actual HTTP commands. */
final class StudentSectionProgramJourneySetup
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
        $catalog = new SqlCatalogRevisionRepository($sis->sql);
        $references = new SqlClassificationRepository($sis->sql);
        $classifications = new ClassificationService(
            $references,
            $catalog,
            $sis->access,
            $sis->transactions,
            $sis->audit
        );
        $campus = new EntityId($classifications->save(
            ClassificationKind::Campus,
            null,
            'MAIN',
            'Fictional Main',
            true,
            null
        )['id']);
        $sections = new SectionClassificationService(
            new SqlSectionClassificationRepository($sis->sql, $references),
            $references,
            $catalog,
            $sis->access,
            $sis->transactions,
            $sis->audit
        );
        $sections->assign(
            $offering->section->id,
            null,
            $campus,
            null,
            $sections->show($offering->section->id)['revision']
        );
        $other = EntityId::generate();
        $sis->sql->insert('sis_programs', [
            'id' => $other->value, 'code' => 'OTHER', 'title' => 'Fictional other program',
        ]);
        $offering->bind();
        $offering->select($offering->publish());
        return [
            'section' => $offering->section->id->value,
            'eligibility_other' => $other->value,
            'eligibility_campus' => $campus->value,
        ];
    }

    public static function owner(SisFixture $sis): Person
    {
        return self::account($sis, 'Browser Student', 'student');
    }

    public static function create(SisFixture $sis): array
    {
        $officer = self::account($sis, 'Eligibility Registrar', 'registrar');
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
            'eligibility.' . $key . '@example.invalid',
            'elig_' . $key,
            Password::hash('Fictional eligibility journey password only.')
        );
    }
}
