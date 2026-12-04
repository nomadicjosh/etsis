<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Shared\ValueObject\EntityId;
use SisFixture;

/** A canonical admissions officer only; the browser submits and corrects the application. */
final class StudentApplicationCorrectionJourneySetup
{
    public static function create(SisFixture $sis): array
    {
        $officer = $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            'Admissions Officer',
            'admissions.officer@example.invalid',
            'answer_officer',
            \Codefy\Framework\Support\Password::hash('Fictional admissions officer password only.'),
        );
        $sis->access->actor = $officer->ownerUserId;
        StudentJourneyStaffSetup::grant($sis, [
            'admin:dashboard', 'sis:admissions:manage', 'sis:admissions:amend', 'sis:admissions:offers',
        ]);
        return ['checked_authority' => true];
    }
}
