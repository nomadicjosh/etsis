<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Access\Enum\GrantKind;
use Domain\Aid\ValueObject\AttendanceCosts;
use Domain\Aid\ValueObject\PellPaymentLimits;
use Domain\Aid\ValueObject\PellPriorTerms;
use Domain\Aid\ValueObject\PellReview;
use Domain\Shared\ValueObject\EntityId;

final class PellReconciliationFixture
{
    public EligibilityFixture $f;
    public EntityId $prior;
    public array $priorInput;

    public function __construct(int $priorCredits = 12000)
    {
        require_once __DIR__ . '/EligibilityFixture.php';
        require_once __DIR__ . '/SapAssessmentFixture.php';
        require_once __DIR__ . '/SapOutcomeFixture.php';
        $assessment = new SapAssessmentFixture(new \DateTimeImmutable('2026-12-01T12:00:00Z'));
        $s = $assessment->aid->g->sis;
        $summer = EntityId::generate();
        $s->sql->insert('sis_terms', array_replace($s->sql->one('sis_terms', ['id' => $s->term->value]), [
            'id' => $summer->value, 'code' => 'FICT.PRIOR.SAP', 'starts_on' => '2026-05-01',
            'ends_on' => '2026-07-20', 'add_drop_ends_on' => '2026-05-15',
        ]));
        $measures = array_replace($assessment->assessment(), ['term_id' => $summer->value,
            'evaluated_on' => '2026-12-01']);
        $outcomes = new SapOutcomeFixture($assessment, $measures, [
            'code' => 'FICT.PELL.FALL', 'starts_on' => '2026-08-01', 'ends_on' => '2026-12-20',
            'add_drop_ends_on' => '2026-08-15',
        ]);
        $this->f = new EligibilityFixture($outcomes, ['eligible' => 'Y', 'maximum' => '1',
            'minimum' => '', 'iasg' => '', 'cfh' => '', 'version' => '1']);
        foreach (['sis:aid:costs:read', 'sis:finance:read', 'sis:aid:costs:assign'] as $duty) {
            $permission = $s->sql->one('sis_access_permissions', ['name' => $duty]);
            $assessment->aid->g->roles->assign(
                GrantKind::UserPermission,
                $s->access->actor,
                new EntityId($permission['id']),
                true
            );
        }
        $decision = array_replace($outcomes->decision(), ['occurred_on' => '2026-12-01']);
        $outcome = new EntityId($outcomes->save(null, 0, $decision)['id']);
        $this->deliver($outcome, '2026-12-01');
        $fall = $outcomes->next;
        $this->priorInput = $this->input($fall, 'fall', '2026-12-01');
        $this->priorInput['pell_review']['term_review']['enrolled_credits_milli'] = $priorCredits;
        $this->prior = new EntityId($this->f->save(input: $this->priorInput)['id']);

        $s->clock->time = new \DateTimeImmutable('2026-12-21T12:00:00Z');
        $measures = array_replace($assessment->assessment(), ['policy_version' => 2,
            'term_id' => $fall->value, 'evaluated_on' => '2026-12-21']);
        $outcomes->assessment = new EntityId($assessment->save(null, 0, $assessment->aid->student, $measures)['id']);
        $outcomes->next = EntityId::generate();
        $s->sql->insert('sis_terms', array_replace($s->sql->one('sis_terms', ['id' => $s->term->value]), [
            'id' => $outcomes->next->value, 'code' => 'FICT.PELL.SPRING', 'starts_on' => '2027-01-05',
            'ends_on' => '2027-05-20', 'add_drop_ends_on' => '2027-01-20',
        ]));
        $decision = array_replace($outcomes->decision(), ['prior_status' => null, 'prior_reference' => null]);
        $outcomes->save($outcome, 2, $decision);
        $this->deliver($outcome, '2026-12-21');
    }

    private function deliver(EntityId $id, string $date): void
    {
        $outcomes = $this->f->sap;
        $view = $outcomes->service->show($id);
        $outcomes->save($id, $view['version'], ['kind' => 'delivery',
            'notice_id' => $view['summary']['notice_id'], 'channel' => 'email', 'matches_notice' => true,
            'reference' => 'FICTIONAL.PRIVATE.DELIVERY', 'occurred_on' => $date]);
    }

    public function input(EntityId $period, string $role, string $date): array
    {
        $input = $this->f->input();
        $input['period_id'] = $period->value;
        foreach ($input['findings'] as &$finding) {
            $finding['reviewed_on'] = $date;
        }
        unset($finding);
        $costs = array_fill_keys(AttendanceCosts::COMPONENTS, 0);
        $costs['tuition'] = 900000;
        $costs['food'] = 50000;
        $input['pell_review'] = ['findings' => array_fill_keys(PellReview::CHECKS, [
            'status' => 'satisfied', 'reviewed_on' => $date, 'reference' => 'FICTIONAL.PRIVATE.COD',
        ]), 'leu_milli' => 500000, 'outcome' => 'clear', 'qualified' => true,
            'cost_review' => ['calendar' => 'semester', 'year_hours_milli' => 24000, 'period_hours_milli' => 12000,
                'year_weeks' => 30, 'period_weeks' => 15, 'costs' => $costs,
                'reference' => 'FICTIONAL.PRIVATE.ANNUAL', 'qualified' => true,
                'scope' => 'ordinary_at_least_half_time', 'method' => 'total_lesser_fraction'],
            'scheduled_review' => ['qualified' => true],
            'term_review' => ['scope' => 'traditional_formula_one', 'term_role' => $role, 'fall_spring_weeks' => 30,
                'full_time_credits_milli' => 12000, 'enrolled_credits_milli' => 9000,
                'evidence_on' => $date, 'reference' => 'FICTIONAL.PRIVATE.TERM', 'qualified' => true],
            'payment_review' => null];
        return $input;
    }

    public function current(int $paid = 369750): array
    {
        $input = $this->input($this->f->sap->next, 'spring', '2026-12-21');
        $input['pell_review']['payment_review'] = ['scope' => PellPriorTerms::SCOPE,
            'annual_limit_percent' => 100, 'annual_used_units' => PellPaymentLimits::percentage('50'),
            'year_round_qualified' => false, 'rounding' => 'cents',
            'previous_periods' => null, 'previous_paid_minor' => null, 'current_paid_minor' => 0,
            'prior_reviews' => [['id' => $this->prior->value, 'version' => 1,
                'paid_minor' => $paid, 'reference' => 'FICTIONAL.PRIVATE.SETTLED.PAYMENT']],
            'reference' => 'FICTIONAL.PRIVATE.RECONCILIATION', 'policy_reference' => 'FICTIONAL.PRIVATE.POLICY',
            'qualified' => true];
        return $input;
    }
}
