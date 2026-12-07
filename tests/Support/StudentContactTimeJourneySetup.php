<?php

declare(strict_types=1);

namespace Tests\Support;

use Codefy\Framework\Support\Password;
use Domain\Access\AccessDefinition;
use Domain\Access\Enum\DefinitionKind;
use Domain\Access\Enum\GrantKind;
use Domain\Person\Person;
use Domain\Registration\ValueObject\DropWindows;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use SisFixture;

/** Canonical fictional accounts and retained offering input; student outcomes use actual HTTP commands. */
final class StudentContactTimeJourneySetup
{
    public static function references(SisFixture $sis): array
    {
        require_once __DIR__ . '/OfferingCreditFixture.php';
        $faculty = self::account($sis, 'Contact Instructor', 'faculty');
        $section = $sis->section(fee: 10000, faculty: $faculty->ownerUserId);
        $offering = new OfferingCreditFixture($sis, section: $section);
        $sis->gradeScale([
            ['code' => 'P', 'min_score_milli' => 0, 'max_score_milli' => 100000,
                'points_milli' => 0, 'passes' => true, 'counts_gpa' => false],
            ['code' => 'W', 'min_score_milli' => null, 'max_score_milli' => null,
                'points_milli' => 0, 'passes' => false, 'counts_gpa' => false],
        ]);
        $sis->publishDropPolicy($sis->term, -1, new DropWindows([['through' => null, 'grade_code' => 'W']]));
        $sis->sectionContactHours()->save($section->id, 150, 0);
        $offering->bind();
        $offering->select($offering->publish());
        return ['section' => $section->id->value, 'contact_faculty' => $faculty->ownerUserId->value];
    }

    public static function owner(SisFixture $sis): Person
    {
        return self::account($sis, 'Browser Student', 'student');
    }

    public static function create(SisFixture $sis, array $academic): array
    {
        $officer = self::account($sis, 'Contact Registrar', 'registrar');
        $sis->access->actor = $officer->ownerUserId;
        StudentJourneyStaffSetup::grant($sis, [
            'admin:dashboard', 'sis:student:read', 'sis:catalog:manage', 'sis:registration:manage',
        ]);
        $permission = $sis->sql->rows('sis_access_permissions', ['name' => 'admin:dashboard'], 1)[0];
        $roles = new SqlAccessRepository($sis->sql);
        $role = new AccessDefinition(
            EntityId::generate(),
            'fictional_contact_faculty',
            'Fictional contact instructor.'
        );
        $roles->add(DefinitionKind::Role, $role);
        $roles->assign(GrantKind::UserRole, new EntityId($academic['contact_faculty']), $role->id, true);
        $roles->assign(GrantKind::RolePermission, $role->id, new EntityId($permission['id']), true);
        return ['checked_authority' => true];
    }

    private static function account(SisFixture $sis, string $surname, string $key): Person
    {
        return $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            $surname,
            'contact.' . $key . '@example.invalid',
            'contact_' . $key,
            Password::hash('Fictional contact-time journey password only.')
        );
    }
}
