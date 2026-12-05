<?php

declare(strict_types=1);

namespace Tests\Support;

use Codefy\Framework\Support\Password;
use DateTimeImmutable;
use Domain\Catalog\Course;
use Domain\Person\Person;
use Domain\Shared\ValueObject\EntityId;
use SisFixture;

/** Canonical fictional accounts and reference definitions; actual academic decisions use HTTP. */
final class StudentAcademicSourceJourneySetup
{
    public static function references(SisFixture $sis): array
    {
        $sis->clock->time = new DateTimeImmutable('2027-08-20T10:00:00-07:00');
        $course = new Course(EntityId::generate(), 'SOURCE.202', 'Fictional corrected academic course', 3000);
        $sis->registration->addCourse($course);
        $version = $sis->publishCourse($course->id);
        $target = EntityId::generate();
        $term = $sis->sql->rows('sis_terms', ['id' => $sis->term->value], 1)[0];
        $sis->sql->insert('sis_terms', array_replace($term, [
            'id' => $target->value, 'code' => '27/SP', 'starts_on' => '2027-01-04',
            'ends_on' => '2027-05-20', 'add_drop_ends_on' => '2027-01-20',
        ]));
        $sis->fees()->savePolicy('transcript', 1, 0, 'USD', true);
        return ['replacement_course' => $course->id->value, 'replacement_version' => $version->value,
            'replacement_code' => $course->code, 'posting_term' => $target->value];
    }

    public static function owner(SisFixture $sis): Person
    {
        return self::account($sis, 'Browser Student', 'student');
    }

    public static function create(SisFixture $sis): array
    {
        $officer = self::account($sis, 'Source Registrar', 'registrar');
        $sis->access->actor = $officer->ownerUserId;
        StudentJourneyStaffSetup::grant($sis, [
            'admin:dashboard', 'sis:student:read', 'sis:person:manage', 'sis:transcript:manage',
            'sis:gradebook:manage', 'sis:gradebook:amend', 'sis:gradebook:closed',
            'sis:academic:course:amend', 'sis:academic:placement:amend',
        ]);
        return ['checked_authority' => true];
    }

    private static function account(SisFixture $sis, string $surname, string $key): Person
    {
        return $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            $surname,
            'sources.' . $key . '@example.invalid',
            'sources_' . $key,
            Password::hash('Fictional academic source password only.'),
        );
    }
}
