<?php

declare(strict_types=1);

namespace Tests\Support;

use Codefy\Framework\Support\Password;
use Domain\Person\Person;
use Domain\Shared\ValueObject\EntityId;
use SisFixture;

/** Canonical accounts and explicit duties; student exceptions and observations belong to actual HTTP commands. */
final class StudentDegreeExceptionJourneySetup
{
    public static function owner(SisFixture $sis): Person
    {
        return self::account($sis, 'Browser Student', 'student');
    }

    public static function create(SisFixture $sis): array
    {
        $officer = self::account($sis, 'Degree Registrar', 'registrar');
        $sis->access->actor = $officer->ownerUserId;
        StudentJourneyStaffSetup::grant($sis, [
            'admin:dashboard', 'sis:student:read', 'sis:degree-audit:assign', 'sis:degree-audit:adjust',
            'sis:degree-audit:record', 'sis:gradebook:manage', 'sis:gradebook:amend',
            'sis:registration:manage', 'sis:graduation:review', 'sis:graduation:confer',
        ]);
        return ['checked_authority' => true];
    }

    private static function account(SisFixture $sis, string $surname, string $key): Person
    {
        return $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            $surname,
            'exceptions.' . $key . '@example.invalid',
            'exceptions_' . $key,
            Password::hash('Fictional degree exception journey password only.'),
        );
    }
}
