<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Person\Person;
use Domain\Shared\ValueObject\EntityId;
use SisFixture;

/** A canonical profile/transcript officer; the browser makes all student and identity decisions. */
final class StudentIdentityJourneySetup
{
    public static function owner(SisFixture $sis): Person
    {
        return $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            'Browser Student',
            'identity.student@example.invalid',
            'identity_student',
            \Codefy\Framework\Support\Password::hash('Fictional identity student password only.'),
        );
    }

    public static function create(SisFixture $sis, bool $links = false): array
    {
        $officer = $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            'Identity Officer',
            'identity.officer@example.invalid',
            'identity_officer',
            \Codefy\Framework\Support\Password::hash('Fictional identity officer password only.'),
        );
        $sis->access->actor = $officer->ownerUserId;
        StudentJourneyStaffSetup::grant($sis, [
            'admin:dashboard', 'admin:edit:user', 'sis:person:manage', 'sis:person:assign-id',
            'sis:student:read', 'sis:transcript:manage',
            ...($links ? ['admin:sso:link'] : []),
        ]);
        return ['checked_authority' => true];
    }
}
