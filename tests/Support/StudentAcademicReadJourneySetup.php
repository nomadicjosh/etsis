<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Access\Enum\GrantKind;
use Domain\Registration\Service\SectionCourseBindingService;
use Domain\Shared\ValueObject\EntityId;
use EventStoreFixture;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use Infrastructure\Persistence\Repository\SqlCatalogRevisionRepository;
use Infrastructure\Persistence\Repository\SqlSectionCourseBindingRepository;
use SisFixture;

/** Published reference sections only; native owner HTTP creates every enrollment and academic result. */
final class StudentAcademicReadJourneySetup
{
    public static function create(SisFixture $sis, bool $placement = false, bool $unbound = false): array
    {
        require_once __DIR__ . '/StudentSpecializationRequirementJourneySetup.php';
        $sis->gradeScale([
            ['code' => 'W', 'min_score_milli' => 0, 'max_score_milli' => 49999,
                'points_milli' => 0, 'passes' => false, 'counts_gpa' => false],
            ['code' => 'B', 'min_score_milli' => 50000, 'max_score_milli' => 89999,
                'points_milli' => 3000, 'passes' => true, 'counts_gpa' => true],
            ['code' => 'A', 'min_score_milli' => 90000, 'max_score_milli' => 100000,
                'points_milli' => 4000, 'passes' => true, 'counts_gpa' => true],
        ]);
        $window = $sis->windowPolicies()->review(
            $sis->term,
            new \Domain\Registration\RegistrationWindow(new \Domain\Shared\ValueObject\DateRange(
                new \DateTimeImmutable('2026-08-01'),
                new \DateTimeImmutable('2026-08-31')
            ), 30),
            0,
            'Fictional explicitly approved academic-reader registration policy.'
        );
        $sis->windowPolicies()->publish($sis->term, $window['review_token']);
        $result = StudentSpecializationRequirementJourneySetup::create($sis, degree: true);
        $bindings = new SectionCourseBindingService(
            new SqlCatalogRevisionRepository($sis->sql),
            $sis->coursePublications(),
            new SqlSectionCourseBindingRepository($sis->sql),
            EventStoreFixture::history($sis->connection->queryBuilder()),
            $sis->access,
            $sis->transactions,
            $sis->audit,
            $sis->dropCipher,
            $sis->clock
        );
        $sections = [];
        for ($n = 0; $n < 20; $n++) {
            if ($placement && $n === 0) {
                $section = new \Domain\Registration\Section(
                    EntityId::generate(),
                    new EntityId($result['degree_course']),
                    $sis->term,
                    null,
                    'FICTIONAL-PLACEMENT-01',
                    20,
                    true,
                    true,
                    new \Domain\Finance\ValueObject\Money(0, 'USD'),
                );
                $sis->registration->addSection($section);
                $version = new EntityId($result['degree_course_version']);
            } else {
                $section = $sis->section(fee: 0);
                $version = $sis->publishCourse($section->courseId);
            }
            if (!$unbound || $n !== 0) {
                $review = $bindings->review($section->id, $version, 'Fictional academic-read offering.');
                $bindings->commit($section->id, $review['review_token']);
            }
            $sections[] = $section->id->value;
        }
        $access = new SqlAccessRepository($sis->sql);
        $permissions = $unbound ? ['sis:gradebook:manage', 'sis:gradebook:amend'] : ['sis:gradebook:manage'];
        foreach ($permissions as $name) {
            $permission = $sis->sql->rows('sis_access_permissions', ['name' => $name], 1)[0];
            $access->assign(GrantKind::UserPermission, $sis->access->actor, new EntityId($permission['id']), true);
        }
        return $result + ['academic_read_sections' => $sections, 'placement_section' => $sections[0]];
    }
}
