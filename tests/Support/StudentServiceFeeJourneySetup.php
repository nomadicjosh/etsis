<?php

declare(strict_types=1);

namespace Tests\Support;

use Codefy\Framework\Support\Password;
use Domain\Person\Person;
use Domain\Shared\ValueObject\EntityId;
use SisFixture;

/** Canonical fictional accounts; all receipts, waivers, refunds and requests use actual HTTP commands. */
final class StudentServiceFeeJourneySetup
{
    public static function owner(SisFixture $sis): Person
    {
        return self::account($sis, 'Browser Student', 'student');
    }

    public static function create(SisFixture $sis, bool $assisted = false): array
    {
        $officer = self::account($sis, 'Fee Registrar', 'registrar');
        $sis->access->actor = $officer->ownerUserId;
        StudentJourneyStaffSetup::grant($sis, [
            ...($assisted ? ['sis:admissions:manage'] : []),
            'admin:dashboard', 'sis:person:manage', 'sis:student:read', 'sis:fees:manage', 'sis:transcript:manage',
        ]);
        return ['checked_authority' => true];
    }

    private static function account(SisFixture $sis, string $surname, string $key): Person
    {
        return $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            $surname,
            'fees.' . $key . '@example.invalid',
            'fees_' . $key,
            Password::hash('Fictional service fee password only.'),
        );
    }
}
