<?php

declare(strict_types=1);

namespace Tests\Support;

use Codefy\Framework\Support\Password;
use Domain\Access\AccessDefinition;
use Domain\Access\Enum\DefinitionKind;
use Domain\Access\Enum\GrantKind;
use Domain\Catalog\Course;
use Domain\Catalog\ValueObject\ClassificationSnapshot;
use Domain\Catalog\ValueObject\CourseClassifications;
use Domain\Person\Person;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use Infrastructure\Persistence\Repository\SqlClassificationRepository;
use SisFixture;

/** Canonical accounts and reference publications only; grades, assignment and approvals use real HTTP commands. */
final class StudentGraduateApprovalJourneySetup
{
    public static function references(SisFixture $sis, bool $selectable = false): array
    {
        require_once __DIR__ . '/StudentGraduatePolicyJourneySetup.php';
        require_once __DIR__ . '/ReusableGroupFixture.php';
        $requirements = new \ReusableGroupFixture($sis);
        $references = StudentGraduatePolicyJourneySetup::references($sis, $requirements->year, $selectable);
        $sis->gradeScale([
            ['code' => 'A', 'min_score_milli' => 0, 'max_score_milli' => 100000,
                'points_milli' => 4000, 'passes' => true, 'counts_gpa' => true],
            ['code' => 'W', 'min_score_milli' => null, 'max_score_milli' => null,
                'points_milli' => 0, 'passes' => false, 'counts_gpa' => false],
        ]);
        $course = new Course(EntityId::generate(), 'APP.101', 'Fictional undergraduate foundation', 3000);
        $sis->registration->addCourse($course);
        $section = new \Domain\Registration\Section(
            EntityId::generate(),
            $course->id,
            $sis->term,
            null,
            'APP.101.A',
            20,
            true,
            true,
            new \Domain\Finance\ValueObject\Money(0, 'USD')
        );
        $sis->registration->addSection($section);
        $offering = new OfferingCreditFixture($sis, section: $section);
        $level = new EntityId($references['undergraduate_level']);
        $classifications = new SqlClassificationRepository($sis->sql);
        $row = $classifications->get($level);
        $classifications->assign(
            $course->id,
            new CourseClassifications(academicLevel: new ClassificationSnapshot($level, $row['code'], $row['title']))
        );
        $offering->bind();
        $offering->select($offering->publish());
        if ($selectable) {
            $other = new OfferingCreditFixture($sis);
            $classifications->assign(
                $other->section->courseId,
                new CourseClassifications(academicLevel: new ClassificationSnapshot($level, $row['code'], $row['title']))
            );
            $other->range();
            $other->bind();
            $other->choose(null, true);
            $other->select($other->publish());
            $references['replacement_section'] = $other->section->id->value;
            $references['replacement_section_code'] = $other->section->code;
        }
        $requirements->definition['length_months'] = 48;
        $requirements->saveDegree();
        $published = $requirements->publishDegree();
        return $references + [
            'degree' => $requirements->degree->value,
            'requirements_version' => $published['operation_id'],
            'graduate_source_section' => $offering->section->id->value,
        ];
    }

    public static function owner(SisFixture $sis): Person
    {
        return StudentGraduatePolicyJourneySetup::owner($sis);
    }

    public static function create(SisFixture $sis, EntityId $student, array $references): array
    {
        $context = StudentGraduatePolicyJourneySetup::create($sis, $student, $references);
        $registrar = $sis->access->actor;
        $advisor = $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            'Assigned Advisor',
            'graduate.advisor@example.invalid',
            'graduate_advisor',
            Password::hash('Fictional graduate advisor password only.')
        );
        $sis->sql->insert('sis_employees', [
            'id' => EntityId::generate()->value, 'person_id' => $advisor->id->value,
            'job_title' => 'Fictional academic advisor', 'active' => 1,
        ]);
        $access = new SqlAccessRepository($sis->sql);
        foreach (
            [
            [$registrar, [
                'sis:registration:graduate-override', 'sis:advising:manage',
                'sis:gradebook:manage', 'sis:degree-audit:assign',
            ]],
            [$advisor->ownerUserId, ['sis:registration:graduate-advisor-approve']],
            ] as [$actor, $duties]
        ) {
            foreach ($duties as $name) {
                $permission = $sis->sql->rows('sis_access_permissions', ['name' => $name], 1)[0];
                $access->assign(GrantKind::UserPermission, $actor, new EntityId($permission['id']), true);
            }
        }
        // The portal recognizes the ordinary faculty capability; no institutional approval duty is inherited.
        $faculty = $sis->sql->rows('sis_access_roles', ['name' => 'faculty'], 1)[0] ?? null;
        $facultyId = $faculty === null ? EntityId::generate() : new EntityId($faculty['id']);
        if ($faculty === null) {
            $access->add(
                DefinitionKind::Role,
                new AccessDefinition($facultyId, 'faculty', 'Fictional faculty capability.')
            );
        }
        $access->assign(GrantKind::UserRole, $advisor->ownerUserId, $facultyId, true);
        $sis->access->actor = $registrar;
        return $context + ['advisor_user' => $advisor->ownerUserId->value, 'advisor_person' => $advisor->id->value];
    }
}
