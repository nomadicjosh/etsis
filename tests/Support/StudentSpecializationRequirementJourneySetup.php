<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\DegreeAudit\ValueObject\AuditRequirementsV3;
use Domain\Shared\ValueObject\EntityId;
use Domain\DegreeAudit\Service\CourseGroupService;
use Domain\DegreeAudit\Service\RequirementsService;
use Domain\DegreeAudit\ValueObject\CourseGroupDefinition;
use Domain\DegreeAudit\ValueObject\CourseGroupDefinitionV2;
use EventStoreFixture;
use SisFixture;

/** Reference publications only; every student assignment is made by the native HTTP journey. */
final class StudentSpecializationRequirementJourneySetup
{
    public static function create(
        SisFixture $sis,
        bool $degree = false,
        bool $completionWindow = false,
        ?int $cardGrade = null,
        bool $transferOnly = false,
        bool $savedCourseRules = false,
        ?int $reviewAgeMonths = null,
        bool $completionSincePursuitStart = false,
    ): array {
        require_once __DIR__ . '/StudentSpecializationJourneySetup.php';
        $result = StudentSpecializationJourneySetup::create($sis);
        $history = EventStoreFixture::history($sis->connection->queryBuilder());
        $rules = new \Domain\Rules\Service\CourseRuleService(
            new \Infrastructure\Persistence\Repository\SqlCourseRuleRepository($sis->sql),
            new \Domain\Catalog\Service\PublishedCourseReader($history),
            $sis->access,
            $sis->transactions,
            $sis->audit,
            $sis->clock
        );
        $groups = new CourseGroupService(
            new \Infrastructure\Persistence\Repository\SqlCourseGroupRepository($sis->sql),
            new \Domain\Catalog\Service\PublishedCourseReader($history),
            $history,
            $sis->access,
            $sis->transactions,
            $sis->audit,
            $sis->dropCipher,
            $sis->clock,
            $sis->gradingScales(),
            $rules,
            new \Infrastructure\Persistence\Repository\SqlTransferInstitutionDirectory($sis->sql),
            new \Infrastructure\Persistence\Repository\SqlAccessRepository($sis->sql)
        );
        $degrees = new RequirementsService(
            new \Infrastructure\Persistence\Repository\SqlRequirementsRepository($sis->sql),
            $sis->coursePublications(),
            $history,
            $sis->access,
            $sis->transactions,
            $sis->audit,
            $sis->dropCipher,
            $sis->clock,
            $groups,
            new \Domain\DegreeAudit\Service\RequirementProgramContext(
                new \Infrastructure\Persistence\Repository\SqlProgramDefinitionRepository($sis->sql),
                new \Domain\Catalog\Service\PublishedProgramReader(
                    $history,
                    new \Infrastructure\Persistence\Repository\SqlProgramDefinitionRepository($sis->sql)
                )
            ),
            new \Domain\DegreeAudit\Service\PublishedRequirementsReader($history)
        );
        $course = $sis->section()->courseId;
        $version = $sis->publishCourse($course);
        $group = EntityId::generate();
        $modernGroup = $transferOnly || $completionWindow || $cardGrade !== null || $savedCourseRules
        || $reviewAgeMonths !== null || $completionSincePursuitStart;
        $groupDefinition = $modernGroup ? CourseGroupDefinitionV2::class : CourseGroupDefinition::class;
        $definition = $groupDefinition::blank('Fictional ART reference group')->definition;
        $definition['min_credits_milli'] = 3000;
        $definition['courses'] = [['course_id' => $course->value, 'version_id' => $version->value]];
        $definition['rules'] = [['id' => EntityId::generate()->value, 'mode' => 'all',
            'minimum_courses' => 1, 'course_ids' => [$course->value]]];
        if ($cardGrade !== null) {
            $definition['rules'][0]['min_course_grade_points_milli'] = $cardGrade;
        }
        if ($transferOnly) {
            $definition['rules'][0]['credit_origin'] = 'transfer';
        }
        if ($completionWindow) {
            $definition['work_eligibility'] = [
                'credit_origin' => 'institutional',
                'completed_from' => '2026-08-08',
                'completed_through' => '2026-08-10',
            ];
        }
        if ($reviewAgeMonths !== null) {
            $definition['work_eligibility'] = [
                'credit_origin' => 'institutional',
                'completed_from' => null,
                'completed_through' => null,
                'max_age_months_at_evaluation' => $reviewAgeMonths,
            ];
        }
        if ($completionSincePursuitStart) {
            $definition['work_eligibility'] = [
                'credit_origin' => 'institutional',
                'completed_from' => null,
                'completed_through' => null,
                'completed_since_pursuit_start' => true,
            ];
        }
        if ($savedCourseRules) {
            $conditions = [
                'DA.MATCH' => ['id' => 'course_id', 'operator' => 'equal', 'value' => $course->value],
                'DA.EXCLUDED' => ['id' => 'course_id', 'operator' => 'not_equal', 'value' => $course->value],
                'DA.LEVEL' => ['id' => 'course_level_number', 'operator' => 'greater', 'value' => 200],
            ];
            foreach ($conditions as $code => $condition) {
                $snapshot = $rules->save(null, null, $code, 'Fictional course rule', [
                    'condition' => 'AND', 'rules' => [$condition],
                ]);
                $definition['rules'][] = [
                    'id' => EntityId::generate()->value,
                    'mode' => 'credits',
                    'minimum_courses' => 0,
                    'minimum_credits_milli' => 1000,
                    'course_ids' => [],
                    'eligibility' => $snapshot,
                ];
            }
        }
        $groups->create($group, new $groupDefinition($definition));
        $approval = $groups->review($group, 'Fictional group reference approval.');
        $groupVersion = $groups->publish($group, $approval['review_token'])['operation_id'];
        $catalog = $sis->sql->rows('sis_program_catalogs', ['id' => $result['specialization_catalog']], 1)[0];
        $draft = $degrees->open(
            $sis->program,
            new EntityId($catalog['year_id']),
            $degree ? null : new EntityId($result['specialization_a'])
        );
        $id = new EntityId($draft['id']);
        $definition = AuditRequirementsV3::blank('Fictional ART requirements')->definition;
        $definition['policies']['repeat_credit'] = 'highest_earned';
        $definition['policies']['repeat_gpa'] = 'all_eligible';
        $definition['policies']['transfer_overall_gpa'] = 'exclude';
        $definition['groups'] = [['group_id' => $group->value, 'version_id' => $groupVersion]];
        $definition['min_credits_milli'] = 6000;
        if ($degree) {
            $definition['length_months'] = 48;
        }
        $definition['min_resident_milli'] = 0;
        $prefix = $degree ? 'degree' : 'specialization';
        for ($n = 1; $n <= 12; $n++) {
            $definition['name'] = ($degree ? 'Fictional degree requirements ' : 'Fictional ART requirements ') . $n;
            $draft = $degrees->save($id, $draft['revision'], new AuditRequirementsV3($definition));
            $review = $degrees->review($id, 'Fictional reference approval.');
            $receipt = $degrees->publish($id, $review['review_token']);
            if ($n <= 2) {
                $result[$prefix . '_requirements_' . $n] = $receipt['operation_id'];
            }
        }
        return $result + [
            $prefix . '_template' => $id->value,
            $prefix . '_course' => $course->value,
            $prefix . '_course_version' => $version->value,
        ];
    }
}
