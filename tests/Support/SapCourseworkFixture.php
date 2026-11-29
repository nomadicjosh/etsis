<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Shared\ValueObject\EntityId;

final class SapCourseworkFixture
{
    public SapAssessmentFixture $sap;
    public EntityId $section;

    public function __construct(bool $grade = true)
    {
        require_once __DIR__ . '/SapAssessmentFixture.php';
        $this->sap = new SapAssessmentFixture();
        $s = $this->sap->aid->g->sis;
        $s->gradeScale(self::grades());
        $row = $s->sql->rows('sis_enrollments', ['student_id' => $this->sap->aid->student->value], 1)[0];
        $this->section = new EntityId($row['section_id']);
        if ($grade) {
            $this->grade('A', 0);
        }
        $this->sap->input['coursework'] = ['repeat_completed' => 'highest_earned',
            'repeat_gpa' => 'highest_grade', 'withdrawal_gpa' => 'exclude'];
        $this->sap->input['outcomes'] = ['warnings_allowed' => true,
            'student_instructions' => 'Fictional approved SAP recovery instructions.'];
        $this->sap->save($this->sap->policy, 1, null, $this->sap->input);
    }

    public static function grades(int $points = 4000): array
    {
        return array_map(static fn(array $g): array => [
            'code' => $g[0], 'min_score_milli' => null, 'max_score_milli' => null,
            'points_milli' => $g[1], 'passes' => $g[2], 'counts_gpa' => $g[3],
        ], [['A', $points, true, true], ['F', 0, false, true], ['I', 0, false, false],
            ['W', 0, false, false], ['TR', 0, true, false]]);
    }

    public function grade(string $code, int $version): void
    {
        $s = $this->sap->aid->g->sis;
        $g = $s->gradeCatalog()->byCode($code, $this->sap->aid->student);
        $s->gradebook()->finalGrade(
            $this->sap->aid->student,
            $this->section,
            new EntityId($g['id']),
            $version,
            reason: 'Fictional actual course grade.'
        );
    }

    public function context(): array
    {
        return ['pursuit_id' => $this->sap->pursuit->value, 'term_id' => $this->sap->aid->g->sis->term->value,
            'policy_id' => $this->sap->policy->value, 'policy_version' => 2];
    }

    public function preview(): array
    {
        return $this->sap->service->courseworkPreview($this->sap->aid->student, $this->context());
    }

    public function assessment(): array
    {
        $e = $this->preview();
        return array_replace(
            $this->sap->assessment(),
            $this->context(),
            array_intersect_key($e['totals'], array_flip(['attempted_milli', 'completed_milli', 'gpa_milli'])),
            ['coursework_hash' => $e['source_hash'], 'source_qualified' => true]
        );
    }
}
