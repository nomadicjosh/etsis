<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Shared\ValueObject\EntityId;
use SisFixture;

/** Canonical profile officer only; profile decisions and follow-up belong to the browser. */
final class StudentProfileJourneySetup
{
    public static function create(SisFixture $sis): array
    {
        $officer = $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            'Profile Officer',
            'profile.officer@example.invalid',
            'profile_officer',
            \Codefy\Framework\Support\Password::hash('Fictional profile officer password only.'),
        );
        $sis->access->actor = $officer->ownerUserId;
        StudentJourneyStaffSetup::grant($sis, ['admin:dashboard', 'sis:person:manage']);
        return ['checked_authority' => true];
    }
}
