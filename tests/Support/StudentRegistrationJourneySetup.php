<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Access\Enum\GrantKind;
use Domain\Access\Enum\DefinitionKind;
use Domain\Access\AccessDefinition;
use Domain\Registration\Service\SectionCourseBindingService;
use Domain\Registration\ValueObject\DropWindows;
use Domain\Shared\ValueObject\EntityId;
use EventStoreFixture;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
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
        'sis:registration:policy',
    ];

    public static function create(SisFixture $sis, string $mode): array
    {
        $roles = new SqlAccessRepository($sis->sql);
        $role = new AccessDefinition(EntityId::generate(), 'fictional_registrar', 'Fictional browser registrar.');
        $roles->add(DefinitionKind::Role, $role);
        $roles->assign(GrantKind::UserRole, $sis->access->actor, $role->id, true);
        foreach (self::DUTIES as $name) {
            $permission = $sis->sql->rows('sis_access_permissions', ['name' => $name], 1)[0]
            ?? throw new \RuntimeException('A fictional registrar duty is missing.');
            $roles->assign(
                $name === 'admin:dashboard' ? GrantKind::RolePermission : GrantKind::UserPermission,
                $name === 'admin:dashboard' ? $role->id : $sis->access->actor,
                new EntityId($permission['id']),
                true
            );
        }
        $sis->gradeScale([
            ['code' => 'W', 'min_score_milli' => 0, 'max_score_milli' => 49999,
                'points_milli' => 0, 'passes' => false, 'counts_gpa' => false],
            ['code' => 'F', 'min_score_milli' => 50000, 'max_score_milli' => 100000,
                'points_milli' => 0, 'passes' => false, 'counts_gpa' => true],
        ]);
        $section = $sis->section(capacity: 1);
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
        $sis->publishDropPolicy($sis->term, -1, new DropWindows([
            ['through' => null, 'grade_code' => 'W'],
        ]));
        $extra = [];
        if ($mode === 'waitlist') {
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
            $sis->service->register($student->id, $section->id, true);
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
