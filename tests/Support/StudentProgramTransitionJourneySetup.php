<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Registration\Section;
use Domain\Registration\Service\SectionCourseBindingService;
use Domain\Shared\ValueObject\EntityId;
use EventStoreFixture;
use Infrastructure\Persistence\Repository\SqlCatalogRevisionRepository;
use Infrastructure\Persistence\Repository\SqlSectionCourseBindingRepository;
use SisFixture;

/** Genuine earlier work and reference setup; the browser changes programs and approves reuse. */
final class StudentProgramTransitionJourneySetup
{
    public static function create(SisFixture $sis, EntityId $student): array
    {
        $sis->gradeScale([
            ['code' => 'P', 'min_score_milli' => 0, 'max_score_milli' => 100000,
                'points_milli' => 0, 'passes' => true, 'counts_gpa' => false],
        ]);
        $old = $sis->workPursuits()->activePursuit($student);
        $credits = $required = [];
        for ($index = 0; $index < 2; $index++) {
            $section = $sis->section(faculty: $sis->access->actor);
            self::publish($sis, $section);
            $enrollment = $sis->service->register($student, $section->id, true);
            $grades = $sis->academicCredits()->choices($student, $section->id, $enrollment->id)['items'];
            $review = $sis->academicCredits()->review(
                $student,
                $section->id,
                $enrollment->id,
                new EntityId(array_column($grades, 'id', 'code')['P']),
                0,
                reason: 'Fictional completed earlier coursework.',
            );
            $sis->academicCredits()->commit($student, $section->id, $review['review_token']);
            $credits[] = $sis->sql->one('sis_academic_credits', ['source_id' => $enrollment->id->value])['id'];
            $required[] = $section->courseId;
        }
        $section = $sis->section();
        foreach ($required as $course) {
            $sis->registration->addPrerequisite($section->courseId, $course);
        }
        self::publish($sis, $section);
        $program = EntityId::generate();
        $sis->sql->insert('sis_programs', ['id' => $program->value, 'code' => 'NEXT',
            'title' => 'Fictional receiving program']);
        $staff = $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            'Program Registrar',
            'program.registrar@example.invalid',
            'program_registrar',
            \Codefy\Framework\Support\Password::hash('Fictional program registrar password only.'),
        );
        $sis->access->actor = $staff->ownerUserId;
        StudentJourneyStaffSetup::grant($sis, [
            'admin:dashboard', 'sis:student:read', 'sis:registration:manage', 'sis:academic-work:scope',
        ]);
        return ['section' => $section->id->value, 'prior_pursuit' => $old->value,
            'next_program' => $program->value, 'prior_credits' => $credits, 'checked_authority' => true];
    }

    private static function publish(SisFixture $sis, Section $section): void
    {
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
        $review = $bindings->review($section->id, $version, 'Fictional published prerequisite course.');
        $bindings->commit($section->id, $review['review_token']);
    }
}
