<?php

declare(strict_types=1);

namespace Tests\Support;

use Codefy\Framework\Support\Password;
use Domain\Person\Person;
use Domain\Registration\RegistrationWindow;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use SisFixture;

/** Canonical account commands and genuine authentication; no browser identity is injected. */
final class StudentAuthenticationJourneySetup
{
    public static function create(SisFixture $sis): Person
    {
        $sis->clock->time = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $today = $sis->clock->now()->setTime(0, 0);
        // Reference scaffolding precedes all application/student decisions in this isolated database.
        $sis->sql->update('sis_terms', [
            'starts_on' => $today->modify('-1 day')->format('Y-m-d'),
            'ends_on' => $today->modify('+30 days')->format('Y-m-d'),
            'add_drop_ends_on' => $today->modify('+5 days')->format('Y-m-d'),
        ], ['id' => $sis->term->value]);
        $sis->transactions->run(fn() => $sis->registration->configureWindow(
            $sis->term,
            new RegistrationWindow(new DateRange($today->modify('-1 day'), $today->modify('+5 days')), 5)
        ));
        $registration = $sis->registrationService();
        $staff = $registration->register(
            EntityId::generate(),
            'Fictional',
            'Browser Registrar',
            'registrar@example.invalid',
            'fictional_registrar',
            Password::hash('Fictional browser registrar password only.')
        );
        $sis->access->actor = $staff->ownerUserId;
        StudentJourneyStaffSetup::grant($sis, [
            'admin:dashboard', 'admin:edit:user', 'sis:person:manage', 'sis:student:read',
        ]);
        return $registration->staff(
            EntityId::generate(),
            'Fictional',
            'Browser Student',
            'student@example.invalid'
        );
    }
}
