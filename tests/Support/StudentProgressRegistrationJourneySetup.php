<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\DegreeAudit\ValueObject\PursuitStart;
use Domain\Shared\ValueObject\EntityId;
use SisFixture;

/** Published unmet requirements on an active non-primary pursuit; actual registration is left to the browser. */
final class StudentProgressRegistrationJourneySetup
{
    public static function create(SisFixture $sis, EntityId $student, array $academic): array
    {
        $target = $sis->workPursuits()->activePursuit($student);
        $requirements = $sis->requirementsReader();
        $review = $requirements->review(
            $student,
            $target,
            new EntityId($academic['degree']),
            new EntityId($academic['requirements_version']),
            new PursuitStart('2027-08-10'),
            'Fictional published requirements for course planning.',
        );
        $requirements->assign($student, $target, $review['review_token']);
        $program = EntityId::generate();
        $sis->sql->insert('sis_programs', [
            'id' => $program->value, 'code' => 'OTHER', 'title' => 'Fictional other primary',
        ]);
        $primary = $sis->assignProgram($student, $program, $sis->term);
        $identity = $sis->admissions->student($student);
        $revision = hash('sha256', json_encode([$identity->id->value, $identity->personId->value,
            $identity->programId->value, $identity->entryTermId->value, $identity->active], JSON_THROW_ON_ERROR));
        $review = $sis->primaryProgramService()->review(
            $student,
            $primary,
            $revision,
            'Fictional separate primary pursuit.',
        );
        $sis->primaryProgramService()->commit($student, $primary, $review['review_token']);
        $other = $sis->section();
        $sis->sql->update('sis_courses', ['code' => $academic['course_code'] . '.EXTRA'], [
            'id' => $other->courseId->value,
        ]);
        return ['target_pursuit' => $target->value, 'primary_pursuit' => $primary->value,
            'planning_section' => $other->id->value] + $academic;
    }
}
