<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Access\Enum\GrantKind;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Service\LoadDeterminationLedger;
use Domain\Student\Service\LoadDeterminationService;
use Infrastructure\Persistence\Repository\SqlLoadDeterminationRepository;
use Infrastructure\Persistence\Repository\SqlStudentRecordRepository;

final class SapApplicabilityFixture
{
    public SapPolicyFixture $f;
    public \ProgramPublicationFixture $catalog;

    public function __construct()
    {
        require_once __DIR__ . '/SapPolicyFixture.php';
        require_once __DIR__ . '/ProgramPublicationFixture.php';
        $this->f = new SapPolicyFixture();
        $s = $this->f->sap->aid->g->sis;
        $this->catalog = new \ProgramPublicationFixture($s);
        $this->grantLoad(true);
    }

    public function grantLoad(bool $allow): void
    {
        $s = $this->f->sap->aid->g->sis;
        $permission = $s->sql->one('sis_access_permissions', ['name' => LoadDeterminationService::PERMISSION]);
        $this->f->sap->aid->g->roles->assign(
            GrantKind::UserPermission,
            $s->access->actor,
            new EntityId($permission['id']),
            $allow
        );
    }

    public function cohort(int $year = 2024): array
    {
        $sap = $this->f->sap;
        $s = $sap->aid->g->sis;
        $calendar = $this->catalog->calendar->year($year);
        $review = $this->catalog->service->review(
            $s->program,
            new EntityId($calendar['id']),
            'Fictional approved curriculum.'
        );
        $release = new EntityId($this->catalog->service->publish($s->program, $review['review_token'])['operation_id']);
        $a = (new SqlStudentRecordRepository($s->sql))->assignment($sap->pursuit);
        $version = $s->programStatusLedger()->cohortContext($a)['binding']['version'] ?? -1;
        $r = $s->studentCatalogs()->review(
            $sap->aid->student,
            $sap->pursuit,
            $release,
            $version,
            'Fictional approved cohort change.'
        );
        $s->studentCatalogs()->commit(
            $sap->aid->student,
            $sap->pursuit,
            $release,
            new EntityId($r['operation_id']),
            $version,
            'Fictional approved cohort change.',
            $r['review_token']
        );
        return ['id' => $calendar['id'], 'code' => $calendar['code']];
    }

    public function load(): EntityId
    {
        $sap = $this->f->sap;
        $s = $sap->aid->g->sis;
        $now = $s->clock->time;
        $s->clock->time = new \DateTimeImmutable('2026-08-10T12:00:00Z');
        $policies = $s->loadPolicies();
        if ($policies->resolve($s->program)['definition'] === null) {
            $p = $policies->review(null, ['bands' => [
                ['code' => 'PART', 'label' => 'Part time', 'min_credits_milli' => 0],
                ['code' => 'FULL', 'label' => 'Full time', 'min_credits_milli' => 3000],
            ]], $policies->view()['revision'], 'Fictional approved load bands.');
            $policies->publish(
                null,
                new EntityId($p['operation_id']),
                $p['definition'],
                $p['revision'],
                $p['reason'],
                $p['review_token']
            );
        }
        $records = new SqlLoadDeterminationRepository($s->sql);
        $service = new LoadDeterminationService(
            $s->enrollmentLoad(),
            $records,
            new SqlStudentRecordRepository($s->sql),
            $s->admissions,
            new \Infrastructure\Persistence\Repository\SqlEnrollmentLoadRepository($s->sql),
            new \Infrastructure\Persistence\Repository\SqlEnrollmentLoadPolicyRepository($s->sql),
            \EventStoreFixture::history($s->connection->queryBuilder()),
            $s->access,
            new class implements \Domain\Advising\Service\AdvisorProgressAccess {
                public function requireAdvisor(EntityId $student, EntityId $pursuit): EntityId
                {
                    throw new \Domain\Shared\Exception\AccessDeniedException();
                }
            },
            $s->transactions,
            $s->audit,
            $s->clock,
            new \Domain\Shared\Service\ReviewProof($s->dropCipher, $s->clock),
            new LoadDeterminationLedger($records, \EventStoreFixture::history($s->connection->queryBuilder()))
        );
        try {
            $r = $service->review($sap->aid->student, $sap->pursuit, $s->term, 'Fictional actual load review.');
            $result = $service->confirm(
                $sap->aid->student,
                $sap->pursuit,
                $s->term,
                new EntityId($r['operation_id']),
                $r['revision'],
                $r['reason'],
                $r['review_token']
            );
            return new EntityId($result['operation_id']);
        } finally {
            $s->clock->time = $now;
        }
    }

    public function schedule(?array $cohort, ?string $load = null, bool $twoLoads = false): void
    {
        $input = $this->f->scheduleInput;
        $input['entries'][0]['categories'] = ['cohort_year_id' => $cohort['id'] ?? null,
            'load_code' => $load];
        if ($twoLoads) {
            $input['entries'][] = $input['entries'][0];
            $input['entries'][1]['categories']['load_code'] = 'PART';
        }
        $version = $this->f->sap->ledger->load($this->f->schedule)['version'];
        $this->f->sap->save($this->f->schedule, $version, null, $input);
    }

    public function match(?EntityId $load = null): array
    {
        return $this->f->sap->service->policyMatch(
            $this->f->sap->aid->student,
            $this->f->sap->pursuit,
            $this->f->sap->aid->g->sis->term,
            $load
        );
    }

    public function assessment(?EntityId $load = null): array
    {
        return array_replace(
            $this->f->sap->assessment(),
            ['policy_version' => 2, 'selection_mode' => 'automatic',
            'selection_hash' => $this->match($load)['selection_hash']],
            $load === null ? [] : ['load_id' => $load->value]
        );
    }
}
