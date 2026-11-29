<?php

declare(strict_types=1);

namespace Tests\Support;

final class SapAcademicYearsFixture
{
    public SapAssessmentFixture $sap;

    public function __construct()
    {
        require_once __DIR__ . '/SapAssessmentFixture.php';
        $this->sap = new SapAssessmentFixture();
        $p = $this->sap->input;
        $p['minimum_gpa_milli'] = 1500;
        $p['academic_years'] = ['program_length' => 'over_two',
            'second_year' => ['basis' => 'c_equivalent', 'minimum_gpa_milli' => 2000]];
        $p['outcomes'] = ['warnings_allowed' => true, 'student_instructions' => 'Fictional approved SAP guidance.'];
        $this->sap->input = $p;
        $this->sap->save($this->sap->policy, 1, null, $p);
    }

    public function assessment(): array
    {
        return array_replace($this->sap->assessment(), ['policy_version' => 2, 'gpa_milli' => 1900,
            'academic_year_review' => ['stage' => 'second_year_end_or_later',
                'reference' => 'FICTIONAL.PRIVATE.YEAR.REVIEW', 'calendar_reviewed' => true]]);
    }
}
