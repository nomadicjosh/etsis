<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Access\AccessDefinition;
use Domain\Access\Enum\DefinitionKind;
use Domain\Access\Enum\GrantKind;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use RuntimeException;
use SisFixture;

/** Explicit fictional institutional role and independent duties; authentication stays injected. */
final class StudentJourneyStaffSetup
{
    public static function grant(SisFixture $sis, array $duties): void
    {
        $roles = new SqlAccessRepository($sis->sql);
        $role = new AccessDefinition(EntityId::generate(), 'fictional_registrar', 'Fictional browser registrar.');
        $roles->add(DefinitionKind::Role, $role);
        $roles->assign(GrantKind::UserRole, $sis->access->actor, $role->id, true);
        foreach ($duties as $name) {
            $permission = $sis->sql->rows('sis_access_permissions', ['name' => $name], 1)[0]
            ?? throw new RuntimeException('A fictional registrar duty is missing.');
            $roles->assign(
                $name === 'admin:dashboard' ? GrantKind::RolePermission : GrantKind::UserPermission,
                $name === 'admin:dashboard' ? $role->id : $sis->access->actor,
                new EntityId($permission['id']),
                true
            );
        }
    }
}
