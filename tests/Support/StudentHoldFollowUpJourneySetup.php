<?php

declare(strict_types=1);

namespace Tests\Support;

use Codefy\Framework\Support\Password;
use Domain\Access\Enum\GrantKind;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use Infrastructure\Persistence\Repository\SqlOfficeRepository;
use SisFixture;

/** Canonical colleague and dated delegation only; all hold/work/student outcomes use HTTP. */
final class StudentHoldFollowUpJourneySetup
{
    public static function create(SisFixture $sis): array
    {
        $colleague = $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            'Follow-up Colleague',
            'hold.colleague@example.invalid',
            'hold_colleague',
            Password::hash('Fictional hold follow-up colleague password only.')
        );
        $permission = $sis->sql->rows('sis_access_permissions', ['name' => 'sis:restrictions:manage'], 1)[0];
        new SqlAccessRepository($sis->sql)->assign(
            GrantKind::UserPermission,
            $colleague->ownerUserId,
            new EntityId($permission['id']),
            true
        );
        $delegate = EntityId::generate();
        new SqlOfficeRepository($sis->sql)->saveDelegation([
            'id' => $delegate->value, 'office_id' => $sis->office->value,
            'user_id' => $colleague->ownerUserId->value, 'starts_on' => '2026-08-01',
            'ends_on' => null, 'active' => 1, 'revision' => 0,
        ], true);
        return ['hold_colleague' => $colleague->ownerUserId->value,
            'hold_office' => $sis->office->value, 'hold_staff' => $sis->access->actor->value];
    }
}
