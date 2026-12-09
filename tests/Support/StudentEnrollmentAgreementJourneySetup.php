<?php

declare(strict_types=1);

namespace Tests\Support;

use Codefy\Framework\Support\Password;
use Domain\Person\Person;
use Domain\Shared\ValueObject\EntityId;
use SisFixture;

/** Canonical fictional identities only; HTTP publishes, assigns, signs and registers. */
final class StudentEnrollmentAgreementJourneySetup
{
    public static function owner(SisFixture $sis): Person
    {
        return self::account($sis, 'Browser Student', 'agreement_student');
    }

    public static function create(SisFixture $sis): array
    {
        $registrar = self::account($sis, 'Agreement Registrar', 'agreement_registrar');
        $sis->access->actor = $registrar->ownerUserId;
        StudentJourneyStaffSetup::grant($sis, ['admin:dashboard', 'sis:student:read', 'sis:person:manage',
            'sis:agreements:read', 'sis:agreements:manage', 'sis:agreements:publish']);
        $nextTerm = EntityId::generate();
        $sis->sql->insert('sis_terms', [
            'id' => $nextTerm->value,
            'code' => '2027SP',
            'starts_on' => '2027-01-11',
            'ends_on' => '2027-05-21',
            'add_drop_ends_on' => '2027-01-22',
        ]);
        return ['checked_authority' => true, 'agreement_next_term' => $nextTerm->value];
    }

    private static function account(SisFixture $sis, string $surname, string $username): Person
    {
        return $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            $surname,
            $username . '@example.invalid',
            $username,
            Password::hash('Fictional agreement password only.')
        );
    }
}
