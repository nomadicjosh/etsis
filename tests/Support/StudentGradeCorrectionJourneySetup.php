<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Shared\ValueObject\EntityId;
use SisFixture;

/** Genuine posted grade and pending request, created by a different fictional officer. */
final class StudentGradeCorrectionJourneySetup
{
    public static function create(SisFixture $sis, EntityId $student): array
    {
        StudentJourneyStaffSetup::grant($sis, [
            'admin:dashboard', 'sis:student:read', 'sis:person:manage',
            'sis:gradebook:amend', 'sis:gradebook:approve',
        ]);
        $sis->gradeScale([
            ['code' => 'A', 'min_score_milli' => 90000, 'max_score_milli' => 100000,
                'points_milli' => 4000, 'passes' => true, 'counts_gpa' => true],
            ['code' => 'B', 'min_score_milli' => 80000, 'max_score_milli' => 89999,
                'points_milli' => 3000, 'passes' => true, 'counts_gpa' => true],
        ]);
        $section = $sis->section(fee: 10000);
        $enrollment = $sis->service->register($student, $section->id, true);
        $ledger = $sis->academicCredits();
        $staff = $sis->access->actor;
        $sis->access->actor = $sis->user();
        try {
            $grades = array_column($ledger->choices($student, $section->id, $enrollment->id)['items'], 'id', 'code');
            $initial = $ledger->review($student, $section->id, $enrollment->id, new EntityId($grades['B']), 0);
            $ledger->commit($student, $section->id, $initial['review_token']);
            $ledger->saveGradeChangePolicy('approval', 0);
            $correction = $ledger->review(
                $student,
                $section->id,
                $enrollment->id,
                new EntityId($grades['A']),
                1,
                reason: 'Fictional corrected marking supported by institutional evidence.'
            );
            $receipt = $ledger->commit($student, $section->id, $correction['review_token']);
        } finally {
            $sis->access->actor = $staff;
        }
        return [
            'section' => $section->id->value,
            'course_code' => $sis->registration->course($section->courseId)->code,
            'grade_request' => $receipt['operation_id'],
            'checked_authority' => true,
        ];
    }
}
