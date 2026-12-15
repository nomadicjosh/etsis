<?php

declare(strict_types=1);

namespace Tests\Support;

use DateTimeImmutable;
use Domain\DegreeAudit\ValueObject\PursuitStart;
use Domain\Shared\ValueObject\EntityId;
use SisFixture;

/** Published curriculum and genuine completed work; graduation decisions are left to the browser. */
final class StudentGraduationJourneySetup
{
    public static function create(
        SisFixture $sis,
        EntityId $student,
        array $academic,
        bool $receiving = false,
    ): array {
        $pursuit = new EntityId($sis->sql->rows('sis_student_programs', ['student_id' => $student->value], 1)[0]['id']);
        $requirements = $sis->requirementsReader();
        $review = $requirements->review(
            $student,
            $pursuit,
            new EntityId($academic['degree']),
            new EntityId($academic['requirements_version']),
            new PursuitStart('2027-08-10'),
            'Fictional assigned published graduation requirements.'
        );
        $requirements->assign($student, $pursuit, $review['review_token']);
        $section = new EntityId($academic['section']);
        $enrollment = $sis->service->register($student, $section, true)->id;
        $sis->clock->time = new DateTimeImmutable('2027-12-20T10:00:00-08:00');
        $grades = $sis->academicCredits();
        $choices = array_column($grades->choices($student, $section, $enrollment)['items'], 'id', 'code');
        $review = $grades->review($student, $section, $enrollment, new EntityId($choices['A']), 0);
        $grades->commit($student, $section, $review['review_token']);
        $dates = $sis->academicDates();
        $review = $dates->review($student, $section, $enrollment, '2027-12-15', 1, 'Fictional verified completion.');
        $dates->commit($student, $section, $review['review_token']);
        if ($receiving) {
            $target = EntityId::generate();
            $program = EntityId::generate();
            $sis->sql->insert('sis_programs', [
                'id' => $program->value,
                'code' => 'NEXT.UG',
                'title' => 'Fictional receiving degree',
            ]);
            new \Infrastructure\Persistence\Repository\SqlStudentRecordRepository($sis->sql)->addAssignment(
                new \Domain\Student\StudentProgram($target, $student, $program, $sis->term),
            );
            $academic['target_pursuit'] = $target->value;
        }
        StudentJourneyStaffSetup::grant($sis, [
            ...($receiving ? ['sis:transfer:manage'] : []),
            'admin:dashboard', 'sis:student:read', 'sis:graduation:review', 'sis:graduation:confer',
            'sis:degree-audit:record',
        ]);
        return ['checked_authority' => true, 'pursuit' => $pursuit->value] + $academic;
    }
}
