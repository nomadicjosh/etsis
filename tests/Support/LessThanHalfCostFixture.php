<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Access\Enum\GrantKind;
use Domain\Aid\ValueObject\AttendanceCosts;
use Domain\Aid\ValueObject\PellLessThanHalfCosts;
use Domain\Shared\ValueObject\EntityId;

final class LessThanHalfCostFixture
{
    public ReleaseYearEligibilityFixture $release;

    public function __construct()
    {
        require_once __DIR__ . '/ReleaseYearEligibilityFixture.php';
        $this->release = new ReleaseYearEligibilityFixture();
        $a = $this->release->f;
        $s = $a->sap->sap->aid->g->sis;
        foreach (['sis:aid:costs:read', 'sis:finance:read', 'sis:aid:costs:assign'] as $duty) {
            $p = $s->sql->one('sis_access_permissions', ['name' => $duty]);
            $a->sap->sap->aid->g->roles->assign(
                GrantKind::UserPermission,
                $s->access->actor,
                new EntityId($p['id']),
                true
            );
        }
    }

    public function input(bool $living = true, int $total = 0, int $consecutive = 0): array
    {
        $input = $this->release->input();
        $costs = array_fill_keys(AttendanceCosts::COMPONENTS, 0);
        $costs['tuition'] = 900000;
        $costs['food'] = $living ? 50000 : 0;
        $costs['housing'] = $living ? 100000 : 0;
        $input['pell_review']['cost_review'] = [
            'calendar' => 'semester', 'year_hours_milli' => 24000, 'period_hours_milli' => 12000,
            'year_weeks' => 30, 'period_weeks' => 15, 'costs' => $costs,
            'reference' => 'FICTIONAL.PRIVATE.LESS.HALF.COST', 'qualified' => true,
            'scope' => PellLessThanHalfCosts::SCOPE, 'method' => 'total_lesser_fraction',
            'less_half' => ['include_living' => $living, 'history' => $living ? [
                'observed_on' => '2027-08-01', 'prior_total_thirds' => $total,
                'prior_consecutive_thirds' => $consecutive, 'reference' => 'FICTIONAL.PRIVATE.ALLOWANCE.HISTORY',
                'qualified' => true,
            ] : null],
        ];
        return $input;
    }

    public function term(string $code, string $start, string $end): EntityId
    {
        $a = $this->release->f;
        $s = $a->sap->sap->aid->g->sis;
        $id = EntityId::generate();
        $s->sql->insert('sis_terms', array_replace($s->sql->one('sis_terms', ['id' => $a->sap->next->value]), [
            'id' => $id->value, 'code' => $code, 'starts_on' => $start, 'ends_on' => $end,
            'add_drop_ends_on' => $start,
        ]));
        return $id;
    }

    public function forTerm(EntityId $term, int $prior = 0, int $consecutive = 0): array
    {
        $input = $this->input(total: $prior, consecutive: $consecutive);
        $input['period_id'] = $term->value;
        $input['outcome'] = $input['pell_review']['outcome'] = 'follow_up';
        return $input;
    }
}
