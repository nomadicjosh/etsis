<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Access\Enum\GrantKind;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use SisFixture;

/** Independent administrative duty for fictional earlier-row routing; outcomes use HTTP. */
final class StudentHoldRoutingJourneySetup
{
    public static function create(SisFixture $sis): array
    {
        $permission = $sis->sql->rows('sis_access_permissions', ['name' => 'admin:access:manage'], 1)[0];
        new SqlAccessRepository($sis->sql)->assign(
            GrantKind::UserPermission,
            $sis->access->actor,
            new EntityId($permission['id']),
            true
        );
        return ['routing_fixture' => true];
    }
}
