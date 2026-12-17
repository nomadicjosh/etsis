<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Registration\Service\SectionCourseBindingService;
use Domain\Registration\ValueObject\DropWindows;
use Domain\Shared\ValueObject\EntityId;
use EventStoreFixture;
use Infrastructure\Persistence\Repository\SqlCatalogRevisionRepository;
use Infrastructure\Persistence\Repository\SqlSectionCourseBindingRepository;
use SisFixture;

/** Reference/authority scaffolding; actual student outcomes use the ordinary domain commands. */
final class StudentRegistrationJourneySetup
{
    public const array DUTIES = [
        'admin:dashboard', 'sis:student:read', 'sis:person:manage', 'sis:registration:manage',
        'sis:registration:reinstate', 'sis:gradebook:closed', 'sis:registration:waitlist',
        'sis:catalog:manage', 'sis:finance:read',
        'sis:registration:policy', 'sis:registration:waitlist:bypass',
    ];

    /** A real registration followed by fictional cancelled rows for the registration list boundary. */
    public static function pagedRegistrations(
        SisFixture $sis,
        EntityId $student,
        EntityId $section,
        bool $active = false,
    ): EntityId {
        $first = $sis->service->register($student, $section, true)->id;
        for ($index = 0; $index < 100; $index++) {
            $sis->sql->insert('sis_enrollments', [
                'id' => EntityId::generate()->value,
                'student_id' => $student->value,
                'section_id' => $sis->section(20, 0)->id->value,
                'term_id' => $sis->term->value,
                'status' => $active ? 'N' : 'C',
                'registered_at' => '2026-08-10T12:00:00+00:00',
                'status_at' => '2026-08-11T12:00:00+00:00',
                'version' => 0,
            ]);
        }
        return $first;
    }

    public static function create(
        SisFixture $sis,
        string $mode,
        bool $withdrawal = false,
        bool $planWaitlist = false,
        bool $selectable = false,
    ): array {
        StudentJourneyStaffSetup::grant(
            $sis,
            in_array($mode, ['early-return', 'withdrawal-marks'], true)
                ? [...self::DUTIES, 'sis:gradebook:manage'] : self::DUTIES,
        );
        $sis->gradeScale([
            ['code' => 'W', 'min_score_milli' => 0, 'max_score_milli' => 49999,
                'points_milli' => 0, 'passes' => false, 'counts_gpa' => false],
            ['code' => 'F', 'min_score_milli' => 50000, 'max_score_milli' => 100000,
                'points_milli' => 0, 'passes' => false, 'counts_gpa' => true],
        ]);
        $section = $sis->section(capacity: $mode === 'batch' ? 3 : 1);
        if ($selectable) {
            require_once __DIR__ . '/OfferingCreditFixture.php';
            $offering = new OfferingCreditFixture($sis, section: $section);
            $offering->range();
        }
        $version = $sis->publishCourse($section->courseId);
        $bindings = new SectionCourseBindingService(
            new SqlCatalogRevisionRepository($sis->sql),
            $sis->coursePublications(),
            new SqlSectionCourseBindingRepository($sis->sql),
            EventStoreFixture::history($sis->connection->queryBuilder()),
            $sis->access,
            $sis->transactions,
            $sis->audit,
            $sis->dropCipher,
            $sis->clock,
        );
        $review = $bindings->review($section->id, $version, 'Fictional original course definition.');
        $bindings->commit($section->id, $review['review_token']);
        if ($selectable) {
            $offering->choose(null, true);
            $offering->select($offering->publish());
        }
        if ($mode !== 'early-return' || $withdrawal) {
            $sis->publishDropPolicy($sis->term, -1, new DropWindows([
                ['through' => null, 'grade_code' => 'W'],
            ]));
        }
        $extra = [];
        if ($planWaitlist) {
            $other = $sis->section();
            if ($selectable) {
                $otherOffering = new OfferingCreditFixture($sis, section: $other);
                $otherOffering->range();
            }
            $version = $sis->publishCourse($other->courseId);
            $review = $bindings->review($other->id, $version, 'Fictional second course definition.');
            $bindings->commit($other->id, $review['review_token']);
            if ($selectable) {
                $otherOffering->choose(null, true);
                $otherOffering->select($otherOffering->publish());
            }
            $extra['planning_section'] = $other->id->value;
            $extra['replacement_section_code'] = $other->code;
        }
        if (in_array($mode, ['waitlist', 'batch'], true)) {
            $owner = $sis->user();
            $person = $sis->admissionsService()->createPerson($owner, 'Fictional', 'Seat Occupant');
            $application = $sis->admissionsService()->apply(
                $person->id,
                $sis->program,
                $sis->term,
                EntityId::generate()
            );
            $admission = $sis->decisionService()->review($application->id, true, 'Fictional occupant admission.');
            $sis->decisionService()->commit($application->id, $admission['review_token']);
            $student = $sis->matriculate($application->id);
            $sis->service->register($student->id, $section->id, true, creditsMilli: $selectable ? 3000 : null);
            $extra['occupant_student'] = $student->id->value;
            $person = $sis->admissionsService()->createPerson($sis->user(), 'Fictional', 'Later Student');
            $application = $sis->admissionsService()->apply(
                $person->id,
                $sis->program,
                $sis->term,
                EntityId::generate()
            );
            $admission = $sis->decisionService()->review($application->id, true, 'Fictional later admission.');
            $sis->decisionService()->commit($application->id, $admission['review_token']);
            $extra['later_student'] = $sis->matriculate($application->id)->id->value;
        }
        return [
            'section' => $section->id->value,
            'course_code' => $sis->registration->course($section->courseId)->code,
            'checked_authority' => true,
        ] + $extra;
    }
}
