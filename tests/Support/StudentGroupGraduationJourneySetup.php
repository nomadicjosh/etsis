<?php

declare(strict_types=1);

namespace Tests\Support;

use Codefy\Framework\Support\Password;
use Domain\Person\Person;
use Domain\Shared\ValueObject\EntityId;
use SisFixture;

/** Canonical fictional candidates and officer; HTTP creates all coursework and graduation decisions. */
final class StudentGroupGraduationJourneySetup
{
    public static function owner(SisFixture $sis): Person
    {
        return self::account($sis, 'Browser Student', 'student');
    }

    public static function create(SisFixture $sis): array
    {
        $second = self::account($sis, 'Second Graduate', 'second');
        $application = $sis->admissionsService()->apply(
            $second->id,
            $sis->program,
            $sis->term,
            EntityId::generate()
        );
        $review = $sis->decisionService()->review($application->id, true, 'Fictional second admission approval.');
        $sis->decisionService()->commit($application->id, $review['review_token']);
        $student = $sis->matriculate($application->id);
        $officer = self::account($sis, 'Graduation Registrar', 'registrar');
        $sis->access->actor = $officer->ownerUserId;
        StudentJourneyStaffSetup::grant($sis, [
            'admin:dashboard', 'sis:student:read', 'sis:person:manage', 'sis:degree-audit:assign',
            'sis:gradebook:manage', 'sis:gradebook:amend', 'sis:graduation:review',
            'sis:graduation:confer', 'sis:transcript:manage',
        ]);
        $sis->fees()->savePolicy('transcript', 1, 0, 'USD', true);
        return ['checked_authority' => true, 'second_graduate_owner' => $second->ownerUserId->value,
            'second_graduate_student' => $student->id->value];
    }

    private static function account(SisFixture $sis, string $surname, string $key): Person
    {
        return $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            $surname,
            'graduation.' . $key . '@example.invalid',
            'graduation_' . $key,
            Password::hash('Fictional group graduation password only.'),
        );
    }
}
