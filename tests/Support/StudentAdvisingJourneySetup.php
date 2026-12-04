<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Access\Enum\GrantKind;
use Domain\Access\Enum\DefinitionKind;
use Domain\Access\AccessDefinition;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use SisFixture;

/** Canonical fictional office/advisor accounts only; every advising outcome belongs to the browser. */
final class StudentAdvisingJourneySetup
{
    public static function create(SisFixture $sis, EntityId $student): array
    {
        $accounts = $sis->registrationService();
        $advisor = $accounts->register(
            EntityId::generate(),
            'Fictional',
            'Assigned Advisor',
            'assigned.advisor@example.invalid',
            'assigned_advisor',
            \Codefy\Framework\Support\Password::hash('Fictional advisor password only.'),
        );
        $roles = new SqlAccessRepository($sis->sql);
        $faculty = $sis->sql->rows('sis_access_roles', ['name' => 'faculty'], 1)[0] ?? null;
        $facultyId = $faculty === null ? EntityId::generate() : new EntityId($faculty['id']);
        if ($faculty === null) {
            $roles->add(DefinitionKind::Role, new AccessDefinition(
                $facultyId,
                'faculty',
                'Fictional faculty capability.',
            ));
        }
        $roles->assign(GrantKind::UserRole, $advisor->ownerUserId, $facultyId, true);
        foreach (['sis:advising:appointments:manage', 'sis:advising:checkin'] as $duty) {
            $permission = $sis->sql->rows('sis_access_permissions', ['name' => $duty], 1)[0];
            $roles->assign(GrantKind::UserPermission, $advisor->ownerUserId, new EntityId($permission['id']), true);
        }
        $office = $accounts->register(
            EntityId::generate(),
            'Fictional',
            'Advising Office',
            'advising.office@example.invalid',
            'advising_office',
            \Codefy\Framework\Support\Password::hash('Fictional advising office password only.'),
        );
        $sis->access->actor = $office->ownerUserId;
        StudentJourneyStaffSetup::grant($sis, [
            'admin:dashboard', 'sis:student:read', 'sis:advising:manage',
            'sis:advising:appointments:manage', 'sis:advising:appointments:correct', 'sis:advising:checkin',
        ]);
        return ['pursuit' => $sis->workPursuits()->activePursuit($student)->value,
            'advisor_person' => $advisor->id->value, 'advisor_user' => $advisor->ownerUserId->value,
            'checked_authority' => true];
    }
}
