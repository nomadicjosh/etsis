<?php

declare(strict_types=1);

namespace Tests\Support;

use Codefy\Framework\Support\Password;
use Domain\Access\Enum\GrantKind;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use SisFixture;

/** Canonical office accounts and published references; student work and routing use real HTTP commands. */
final class StudentTranscriptRoutingJourneySetup
{
    public static function references(SisFixture $sis): array
    {
        require_once __DIR__ . '/StudentWithdrawalFinanceJourneySetup.php';
        return ['transcript_routing' => true] + StudentWithdrawalFinanceJourneySetup::references($sis);
    }

    public static function create(SisFixture $sis): array
    {
        $result = StudentWithdrawalFinanceJourneySetup::create($sis);
        $operator = $sis->access->actor;
        $roles = new SqlAccessRepository($sis->sql);
        $duties = ['sis:transcript:manage', 'sis:gradebook:manage', 'sis:transcript:policy', 'sis:restrictions:manage'];
        foreach ($duties as $name) {
            $permission = $sis->sql->rows('sis_access_permissions', ['name' => $name], 1)[0];
            $roles->assign(GrantKind::UserPermission, $operator, new EntityId($permission['id']), true);
        }
        $colleague = $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            'Routing Colleague',
            'routing.colleague@example.invalid',
            'routing_colleague',
            Password::hash('Fictional transcript routing password only.'),
        );
        $role = $sis->sql->rows('sis_access_roles', ['name' => 'fictional_registrar'], 1)[0];
        $roles->assign(GrantKind::UserRole, $colleague->ownerUserId, new EntityId($role['id']), true);
        foreach (['sis:transcript:manage', 'sis:student:read'] as $name) {
            $permission = $sis->sql->rows('sis_access_permissions', ['name' => $name], 1)[0];
            $roles->assign(GrantKind::UserPermission, $colleague->ownerUserId, new EntityId($permission['id']), true);
        }
        // The operator may place a fictional hold for the transcript hold journey.
        new \Infrastructure\Persistence\Repository\SqlOfficeRepository($sis->sql)->saveDelegation([
            'id' => EntityId::generate()->value, 'office_id' => $sis->office->value,
            'user_id' => $operator->value, 'starts_on' => '2026-08-01',
            'ends_on' => null, 'active' => 1, 'revision' => 0,
        ], true);
        $sis->access->actor = $operator;
        return ['transcript_hold_office' => $sis->office->value,
            'transcript_colleague' => $colleague->ownerUserId->value,
            'transcript_colleague_person' => $colleague->id->value] + $result;
    }
}
