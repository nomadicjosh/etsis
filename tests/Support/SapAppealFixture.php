<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Access\Enum\GrantKind;
use Domain\Aid\Service\SapOutcomeService;
use Domain\Shared\ValueObject\EntityId;

final class SapAppealFixture
{
    public SapOutcomeFixture $outcomes;
    public EntityId $id;
    public function __construct(bool $timeframeFailure = false)
    {
        require_once __DIR__ . '/SapOutcomeFixture.php';
        $this->outcomes = $f = new SapOutcomeFixture();
        $s = $f->sap->aid->g->sis;
        $p = $s->sql->one('sis_access_permissions', ['name' => SapOutcomeService::APPEAL]);
        $f->sap->aid->g->roles->assign(GrantKind::UserPermission, $s->access->actor, new EntityId($p['id']), true);
        $f->sap->input['outcomes']['appeals'] = ['enabled' => true, 'allow_plans' => true, 'deadline_days' => null];
        $f->sap->save($f->sap->policy, 2, null, $f->sap->input);
        $m = $f->sap->assessment();
        $m['policy_version'] = 3;
        $m['gpa_milli'] = 1900;
        if ($timeframeFailure) {
            $m['remaining_milli'] = 150001;
        }
        $f->sap->save($f->assessment, 1, $f->sap->aid->student, $m);
        $this->id = new EntityId($f->save(null, 0, $f->decision())['id']);
    }

    public function show(string $mode = 'staff'): array
    {
        return $this->outcomes->service->show($this->id, $mode);
    }

    public function save(
        array $input,
        string $mode = 'staff',
        string $reason = 'FICTIONAL.PRIVATE.APPEAL.REASON'
    ): array {
        return $this->outcomes->save($this->id, $this->show($mode)['version'], $input, $mode, $reason);
    }

    public function submit(string $purpose = 'reconsideration'): array
    {
        $this->outcomes->sap->aid->asOwner();
        $r = $this->show('owner');
        return $this->save(['kind' => 'appeal_submitted',
            'notice_id' => $r['summary']['notice_id'],
            'purpose' => $purpose,
            'why_failed' => 'FICTIONAL.PRIVATE.STATEMENT: temporary circumstances affected my work.',
            'what_changed' => 'FICTIONAL.PRIVATE.CHANGE: my study arrangement has changed.'], 'owner');
    }

    public function review(bool $plan = false, bool $approved = true): array
    {
        $this->outcomes->sap->aid->asStaff();
        $r = $this->show();
        return ['kind' => 'appeal_decided', 'appeal_id' => $r['summary']['appeal']['id'],
            'occurred_on' => $this->outcomes->sap->aid->g->sis->clock->now()->format('Y-m-d'), 'approved' => $approved,
            'recovery' => $approved ? ($plan ? 'academic_plan' : 'one_period') : null,
            'feasible' => $approved, 'reference' => 'FICTIONAL.PRIVATE.REVIEW',
            'message' => 'Fictional notice: contact the aid office about this reviewed decision.',
            'plan' => $approved && $plan ? ['terms' => 'Fictional plan: complete the agreed work each period.',
                'finish_on' => '2027-08-20', 'finish_kind' => 'standards'] : null];
    }

    public function agree(bool $accept = true): array
    {
        $this->outcomes->sap->aid->asOwner();
        $r = $this->show('owner');
        return $this->save(['kind' => 'plan_agreed', 'appeal_id' => $r['summary']['appeal']['id'],
            'notice_id' => $r['summary']['notice_id'], 'accept' => $accept], 'owner');
    }

    public function monitor(bool $met = true, bool $complete = false): array
    {
        $r = $this->show();
        $f = $this->outcomes;
        return ['kind' => 'plan_reviewed', 'appeal_id' => $r['summary']['plan']['id'],
            'plan_version' => $r['summary']['plan']['accepted_version'], 'assessment_id' => $f->assessment->value,
            'period_id' => $complete ? null : $f->next->value, 'complete' => $complete, 'conditions_met' => $met,
            'reference' => 'FICTIONAL.PRIVATE.PROGRESS', 'message' => 'Fictional reviewed plan progress notice.',
            'occurred_on' => $f->sap->aid->g->sis->clock->now()->format('Y-m-d'), 'periods_reviewed' => true];
    }
}
