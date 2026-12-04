<?php

declare(strict_types=1);

namespace Tests\Support;

use AcademicCalendarFixture;
use Domain\Catalog\Course;
use Domain\Finance\ValueObject\Money;
use Domain\Person\Person;
use Domain\Registration\RegistrationWindow;
use Domain\Registration\Section;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use SisFixture;

/** Shared form eligibility, future calendars and one offering; no application decision is precreated. */
final class StudentTargetIntakeJourneySetup
{
    public static function references(SisFixture $sis, bool $deferred): array
    {
        $calendar = new AcademicCalendarFixture($sis);
        $calendar->type();
        $terms = [];
        foreach ([2027, 2028, 2029] as $start) {
            $year = $calendar->year($start);
            $term = $sis->sql->rows('sis_term_calendar', ['academic_year_id' => $year['id']], 1)[0];
            $terms[] = new EntityId($term['id']);
        }
        $sis->term = $terms[0];
        $target = EntityId::generate();
        $level = EntityId::generate();
        $sis->sql->insert('sis_programs', [
            'id' => $target->value, 'code' => 'FICT-ARTS', 'title' => 'Fictional target arts',
        ]);
        $sis->sql->insert('sis_catalog_classifications', [
            'id' => $level->value, 'kind' => 'academic_level',
            'code' => 'FICT-UG', 'title' => 'Fictional undergraduate', 'active' => 1,
        ]);
        foreach ([$sis->program, $target] as $program) {
            $sis->sql->insert('sis_program_details', ['id' => $program->value, 'academic_level_id' => $level->value]);
        }
        $course = new Course(EntityId::generate(), 'FICT-TARGET', 'Fictional target course', 3000);
        $sis->registration->addCourse($course);
        $section = new Section(
            EntityId::generate(),
            $course->id,
            $terms[$deferred ? 2 : 1],
            null,
            'FICT-TARGET.01',
            20,
            true,
            true,
            new Money(10000, 'USD')
        );
        $sis->registration->addSection($section);
        $window = new RegistrationWindow(new DateRange(
            $sis->clock->now()->modify('-1 day'),
            $sis->clock->now()->modify('+5 days'),
        ), 5);
        $review = $sis->windowPolicies()->review(
            $section->termId,
            $window,
            0,
            'Fictional advance registration period.'
        );
        $sis->windowPolicies()->publish($section->termId, $review['review_token']);
        return [
            'section' => $section->id->value, 'application_level' => $level->value,
            'target_program' => $target->value, 'target_term' => $terms[1]->value,
            'deferred_term' => $terms[2]->value,
        ];
    }

    public static function owner(SisFixture $sis): Person
    {
        return $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            'Browser Student',
            'target.applicant@example.invalid',
            'target_applicant',
            \Codefy\Framework\Support\Password::hash('Fictional target applicant password only.'),
        );
    }

    public static function create(SisFixture $sis): array
    {
        $officer = $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            'Admissions Officer',
            'target.officer@example.invalid',
            'target_officer',
            \Codefy\Framework\Support\Password::hash('Fictional target officer password only.'),
        );
        $sis->access->actor = $officer->ownerUserId;
        StudentJourneyStaffSetup::grant($sis, ['admin:dashboard', 'sis:admissions:manage', 'sis:admissions:correct',
            'sis:admissions:defer', 'sis:admissions:offers']);
        return ['checked_authority' => true];
    }
}
