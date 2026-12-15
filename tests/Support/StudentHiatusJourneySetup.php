<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Registration\Section;
use Domain\Registration\Service\SectionCourseBindingService;
use Domain\Registration\ValueObject\DropWindows;
use Domain\Shared\ValueObject\EntityId;
use EventStoreFixture;
use Infrastructure\Persistence\Repository\SqlCatalogRevisionRepository;
use Infrastructure\Persistence\Repository\SqlOfficeRepository;
use Infrastructure\Persistence\Repository\SqlSectionCourseBindingRepository;
use SisFixture;

/** Reference setup and a delegated registrar; the browser records all student outcomes. */
final class StudentHiatusJourneySetup
{
    public static function create(SisFixture $sis, bool $reports = false): array
    {
        $sis->gradeScale([
            ['code' => 'W', 'min_score_milli' => 0, 'max_score_milli' => 49999,
                'points_milli' => 0, 'passes' => false, 'counts_gpa' => false],
            ['code' => 'P', 'min_score_milli' => 50000, 'max_score_milli' => 100000,
                'points_milli' => 0, 'passes' => true, 'counts_gpa' => false],
        ]);
        $section = $sis->section();
        $next = $sis->section(fee: 7500);
        self::publish($sis, $section);
        self::publish($sis, $next);
        $sis->publishDropPolicy($sis->term, -1, new DropWindows([
            ['through' => null, 'grade_code' => 'W'],
        ]));
        $registrar = $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            'Readmission Registrar',
            'readmission.registrar@example.invalid',
            'return_registrar',
            \Codefy\Framework\Support\Password::hash('Fictional readmission registrar password only.'),
        );
        $sis->access->actor = $registrar->ownerUserId;
        StudentJourneyStaffSetup::grant($sis, [
            'admin:dashboard', 'sis:student:read', 'sis:registration:manage', 'sis:restrictions:manage',
            ...($reports ? ['sis:reporting:manage', 'sis:reporting:run', 'sis:finance:read'] : []),
        ]);
        new SqlOfficeRepository($sis->sql)->saveDelegation([
            'id' => EntityId::generate()->value, 'office_id' => $sis->office->value,
            'user_id' => $registrar->ownerUserId->value, 'starts_on' => '2026-08-01',
            'ends_on' => null, 'active' => 1, 'revision' => 0,
        ], true);
        return ['section' => $section->id->value, 'next_section' => $next->id->value,
            'next_course_code' => $sis->registration->course($next->courseId)->code,
            'checked_authority' => true];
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
        $review = $bindings->review($section->id, $version, 'Fictional published readmission course.');
        $bindings->commit($section->id, $review['review_token']);
    }
}
