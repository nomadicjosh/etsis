<?php

declare(strict_types=1);

namespace Tests\Support;

use Codefy\Framework\Support\Password;
use Domain\Access\Enum\GrantKind;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use Infrastructure\Persistence\Repository\SqlOfficeRepository;
use SisFixture;

/** Canonical receiver, reference offices and explicit duties/delegations; all handoffs use HTTP. */
final class StudentHoldHandoffJourneySetup
{
    public static function create(SisFixture $sis): array
    {
        $offices = new SqlOfficeRepository($sis->sql);
        $access = new SqlAccessRepository($sis->sql);
        $permission = $sis->sql->rows('sis_access_permissions', ['name' => 'sis:restrictions:handoff'], 1)[0];
        $access->assign(GrantKind::UserPermission, $sis->access->actor, new EntityId($permission['id']), true);
        $references = [];
        foreach (['library' => 'Library', 'bursar' => 'Bursar'] as $key => $name) {
            $office = EntityId::generate();
            $offices->saveOffice([
                'id' => $office->value, 'code' => strtoupper($key), 'name' => 'Fictional ' . $name,
                'active' => 1, 'revision' => 0,
            ], true);
            $delegate = EntityId::generate();
            $offices->saveDelegation([
                'id' => $delegate->value, 'office_id' => $office->value,
                'user_id' => $sis->access->actor->value, 'starts_on' => '2026-08-01',
                'ends_on' => null, 'active' => 1, 'revision' => 0,
            ], true);
            $references['handoff_' . $key] = $office->value;
            $references['handoff_' . $key . '_delegation'] = $delegate->value;
        }
        $receiver = $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            'Receiving Delegate',
            'handoff.receiver@example.invalid',
            'handoff_receiver',
            Password::hash('Fictional hold handoff receiving delegate password only.')
        );
        $permission = $sis->sql->rows('sis_access_permissions', ['name' => 'sis:restrictions:manage'], 1)[0];
        $access->assign(GrantKind::UserPermission, $receiver->ownerUserId, new EntityId($permission['id']), true);
        $offices->saveDelegation([
            'id' => EntityId::generate()->value, 'office_id' => $references['handoff_library'],
            'user_id' => $receiver->ownerUserId->value, 'starts_on' => '2026-08-01',
            'ends_on' => null, 'active' => 1, 'revision' => 0,
        ], true);
        return $references + ['handoff_receiver' => $receiver->ownerUserId->value];
    }
}
