<?php

declare(strict_types=1);

namespace Tests\Support;

use Codefy\Framework\Support\Password;
use Domain\Access\Enum\GrantKind;
use Domain\Person\Person;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use SisFixture;

/** Canonical fictional accounts and explicit duties only; grades and requests run through actual HTTP. */
final class StudentFinalGradeJourneySetup
{
    public static function owner(SisFixture $sis): Person
    {
        return self::account($sis, 'Browser Student', 'student');
    }

    public static function create(SisFixture $sis): array
    {
        $officer = self::account($sis, 'Grading Officer', 'officer');
        $sis->access->actor = $officer->ownerUserId;
        $duties = [
            'admin:dashboard', 'sis:registration:manage', 'sis:student:read',
            'sis:gradebook:manage', 'sis:gradebook:amend',
            'sis:gradebook:approve', 'sis:gradebook:policy', 'sis:academic:credits:amend',
        ];
        StudentJourneyStaffSetup::grant($sis, [...$duties, 'sis:gradebook:certify', 'sis:audit:read']);
        $approver = self::account($sis, 'Independent Registrar', 'approver');
        $access = new SqlAccessRepository($sis->sql);
        $role = $sis->sql->rows('sis_access_roles', ['name' => 'fictional_registrar'], 1)[0];
        $access->assign(GrantKind::UserRole, $approver->ownerUserId, new EntityId($role['id']), true);
        foreach (array_diff($duties, ['admin:dashboard', 'sis:gradebook:policy']) as $name) {
            $permission = $sis->sql->rows('sis_access_permissions', ['name' => $name], 1)[0];
            $access->assign(
                GrantKind::UserPermission,
                $approver->ownerUserId,
                new EntityId($permission['id']),
                true
            );
        }
        return ['checked_authority' => true, 'grade_approver' => $approver->ownerUserId->value];
    }

    private static function account(SisFixture $sis, string $surname, string $key): Person
    {
        return $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            $surname,
            'grading.' . $key . '@example.invalid',
            'grading_' . $key,
            Password::hash('Fictional grading journey password only.'),
        );
    }
}
