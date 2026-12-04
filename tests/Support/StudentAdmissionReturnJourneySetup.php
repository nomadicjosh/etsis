<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Person\Person;
use Domain\Shared\ValueObject\EntityId;
use SisFixture;

/** Canonical accounts and independent duties; all application work belongs to the browser. */
final class StudentAdmissionReturnJourneySetup
{
    public static function owner(SisFixture $sis): Person
    {
        return $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            'Browser Student',
            'return.applicant@example.invalid',
            'return_applicant',
            \Codefy\Framework\Support\Password::hash('Fictional returning applicant password only.'),
        );
    }

    public static function create(SisFixture $sis): array
    {
        $officer = $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            'Admissions Officer',
            'return.officer@example.invalid',
            'return_officer',
            \Codefy\Framework\Support\Password::hash('Fictional admissions return officer password only.'),
        );
        $sis->access->actor = $officer->ownerUserId;
        StudentJourneyStaffSetup::grant($sis, [
            'admin:dashboard', 'sis:admissions:manage', 'sis:admissions:withdraw', 'sis:admissions:offers',
        ]);
        return ['checked_authority' => true];
    }
}
