<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Shared\ValueObject\EntityId;
use SisFixture;

/** Canonical officer and independent duties; the browser records all education and admissions work. */
final class StudentEducationJourneySetup
{
    public static function create(SisFixture $sis): array
    {
        $officer = $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            'Education Officer',
            'education.officer@example.invalid',
            'education_officer',
            \Codefy\Framework\Support\Password::hash('Fictional education officer password only.'),
        );
        $sis->access->actor = $officer->ownerUserId;
        StudentJourneyStaffSetup::grant($sis, [
            'admin:dashboard', 'sis:person:manage', 'sis:admissions:manage', 'sis:admissions:offers',
        ]);
        return ['checked_authority' => true];
    }
}
