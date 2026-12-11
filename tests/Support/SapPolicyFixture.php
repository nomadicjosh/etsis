<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Shared\ValueObject\EntityId;

final class SapPolicyFixture
{
    public SapAssessmentFixture $sap;
    public EntityId $schedule;
    public array $scheduleInput;

    public function __construct(?\SisFixture $fixture = null)
    {
        require_once __DIR__ . '/SapAssessmentFixture.php';
        $this->sap = new SapAssessmentFixture(fixture: $fixture);
        $this->sap->input['minimum_gpa_milli'] = 1500;
        $this->sap->input['pace_numerator'] = 1;
        $this->sap->input['pace_denominator'] = 2;
        $this->sap->input['progression'] = ['basis' => 'attempted_milli', 'bands' => [
            ['from_milli' => 30000, 'minimum_gpa_milli' => 2000, 'pace_numerator' => 2, 'pace_denominator' => 3],
            ['from_milli' => 60000, 'minimum_gpa_milli' => 2500, 'pace_numerator' => 3, 'pace_denominator' => 4],
        ]];
        $this->sap->input['outcomes'] = ['warnings_allowed' => true,
            'student_instructions' => 'Fictional approved SAP recovery guidance.'];
        $this->sap->save($this->sap->policy, 1, null, $this->sap->input);
        $this->scheduleInput = ['record_kind' => 'schedule', 'name' => 'Fictional program SAP schedule',
            'program_id' => $this->sap->input['program_id'], 'active' => true, 'entries' => [[
                'from' => '2026-01-01', 'through' => null,
                'policy_id' => $this->sap->policy->value, 'policy_version' => 2,
            ]]];
        $this->schedule = new EntityId($this->sap->save(null, 0, null, $this->scheduleInput)['id']);
    }

    public function match(): array
    {
        return $this->sap->service->policyMatch(
            $this->sap->aid->student,
            $this->sap->pursuit,
            $this->sap->aid->g->sis->term
        );
    }

    public function assessment(): array
    {
        $m = $this->match();
        return array_replace($this->sap->assessment(), ['policy_version' => 2, 'selection_mode' => 'automatic',
            'selection_hash' => $m['selection_hash']]);
    }
}
