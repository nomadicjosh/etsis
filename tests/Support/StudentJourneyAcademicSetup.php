<?php

declare(strict_types=1);

namespace Tests\Support;

use DateTimeImmutable;
use Domain\Catalog\Service\SpecializationPolicyService;
use Domain\DegreeAudit\ValueObject\CourseGroupDefinitionV2;
use Domain\Finance\ValueObject\Money;
use Domain\Registration\RegistrationWindow;
use Domain\Registration\Section;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlCatalogRevisionRepository;
use Infrastructure\Persistence\Repository\SqlProgramSpecializationRepository;
use Infrastructure\Persistence\Repository\SqlSpecializationPolicyRepository;
use ProgramPublicationFixture;
use ReusableGroupFixture;
use SisFixture;

/** Fictional published reference setup only; student transitions run through the browser and actual HTTP commands. */
final class StudentJourneyAcademicSetup
{
    public static function create(
        SisFixture $sis,
        bool $exceptionRequirements = false,
        ?int $courseGradeMinimum = null,
        bool $receiving = false,
        bool $groupRules = false,
    ): array {
        $sis->clock->time = new DateTimeImmutable('2027-08-10T10:00:00-07:00');
        $sis->gradeScale([
            ['code' => 'A', 'min_score_milli' => 80000, 'max_score_milli' => 100000,
                'points_milli' => 4000, 'passes' => true, 'counts_gpa' => true],
            ['code' => 'B', 'min_score_milli' => 0, 'max_score_milli' => 79999,
                'points_milli' => 3000, 'passes' => true, 'counts_gpa' => true],
        ]);
        $catalog = new ReusableGroupFixture($sis);
        $sis->term = new EntityId(
            $sis->sql->rows('sis_term_calendar', ['academic_year_id' => $catalog->year->value], 1)[0]['id']
        );
        $window = new RegistrationWindow(new DateRange(
            new DateTimeImmutable('2027-08-01T00:00:00-07:00'),
            new DateTimeImmutable('2027-08-29T23:59:00-07:00')
        ), 5);
        $review = $sis->windowPolicies()->review($sis->term, $window, 0, 'Fictional registration period.');
        $sis->windowPolicies()->publish($sis->term, $review['review_token']);
        $group = CourseGroupDefinitionV2::blank('Fictional introductory requirement')->definition;
        $course = $catalog->groupDefinition['courses'][0];
        $group['courses'] = $exceptionRequirements
        ? array_slice($catalog->groupDefinition['courses'], 0, 2) : [$course];
        $group['min_credits_milli'] = 3000;
        $group['rules'] = [[
            'id' => EntityId::generate()->value, 'mode' => 'all', 'minimum_courses' => count($group['courses']),
            'course_ids' => array_column($group['courses'], 'course_id'),
        ]];
        if ($courseGradeMinimum !== null) {
            $group['rules'][0]['min_course_grade_points_milli'] = $courseGradeMinimum;
        }
        if ($groupRules && count($group['courses']) === 2) {
            // The unregistered required course must come first; transfer credit counts only by exception.
            $group['max_transfer_credits_milli'] = 0;
            $group['sequences'] = [[
                'id' => EntityId::generate()->value,
                'first_course_id' => $group['courses'][1]['course_id'],
                'then_course_id' => $group['courses'][0]['course_id'],
                'same_term' => false,
            ]];
        }
        $saved = $catalog->groups->view($catalog->group);
        $catalog->groups->save($catalog->group, $saved['revision'], new CourseGroupDefinitionV2($group));
        $groupVersion = $catalog->publishGroup();
        $catalog->definition['groups'] = [[
            'group_id' => $catalog->group->value, 'version_id' => $groupVersion->value,
        ]];
        $catalog->definition['min_credits_milli'] = $exceptionRequirements ? 6000 : 3000;
        $catalog->definition['min_resident_milli'] = 3000;
        $program = new ProgramPublicationFixture($sis);
        $componentPolicy = new SpecializationPolicyService(
            new SqlSpecializationPolicyRepository($sis->sql),
            new SqlProgramSpecializationRepository($sis->sql),
            new SqlCatalogRevisionRepository($sis->sql),
            $sis->access,
            $sis->transactions,
            $sis->audit,
        );
        $componentPolicy->saveInstitution(0, 2, 1);
        $componentPolicy->saveProgram($sis->program, 0, 0, 2, 'multiple_components');
        $review = $program->service->review($sis->program, $catalog->year, 'Fictional program approval.');
        $program->service->publish($sis->program, $review['review_token']);
        $catalog->saveDegree();
        $requirements = $catalog->publishDegree()['operation_id'];
        $target = [];
        if ($receiving) {
            $next = EntityId::generate();
            $sis->sql->insert('sis_programs', [
                'id' => $next->value,
                'code' => 'NEXT.UG',
                'title' => 'Fictional receiving degree',
            ]);
            $componentPolicy->saveProgram($next, 0, 0, 2, 'multiple_components');
            $review = $program->service->review($next, $catalog->year, 'Fictional receiving program approval.');
            $program->service->publish($next, $review['review_token']);
            $opened = $catalog->degrees->open($next, $catalog->year);
            $degree = new EntityId($opened['id']);
            $catalog->degrees->save(
                $degree,
                0,
                new \Domain\DegreeAudit\ValueObject\AuditRequirementsV3($catalog->definition),
            );
            $review = $catalog->degrees->review($degree, 'Fictional receiving requirements.');
            $published = $catalog->degrees->publish($degree, $review['review_token']);
            $target = [
                'target_program' => $next->value,
                'target_degree' => $degree->value,
                'target_version' => $published['operation_id'],
            ];
        }
        $section = new Section(
            EntityId::generate(),
            new EntityId($course['course_id']),
            $sis->term,
            null,
            'JOURNEY.101',
            20,
            true,
            true,
            new Money(10000, 'USD')
        );
        $sis->registration->addSection($section);
        $binding = $catalog->catalog->bindings()->review(
            $section->id,
            new EntityId($course['version_id']),
            'Fictional retained academic offering.'
        );
        $catalog->catalog->bindings()->commit($section->id, $binding['review_token']);
        $offerings = $catalog->catalog->sectionPublications();
        $offering = $offerings->review(
            $section->id,
            '2027-08-15',
            '2027-12-15',
            'Fictional published instructional period.'
        );
        $published = $offerings->publish($section->id, $offering['review_token']);
        $selection = $offerings->reviewSelection(
            $section->id,
            new EntityId($published['operation_id']),
            'Fictional selected offering publication.'
        );
        $offerings->select($section->id, $selection['review_token']);
        $sis->fees()->savePolicy('transcript', 0, 2500, 'USD', true);
        return $target + [
            'required_course' => $exceptionRequirements ? $group['courses'][1]['course_id'] : null,
            'section' => $section->id->value,
            'degree' => $catalog->degree->value,
            'requirements_version' => $requirements,
            'course_code' => $sis->registration->course($section->courseId)->code,
        ];
    }
}
