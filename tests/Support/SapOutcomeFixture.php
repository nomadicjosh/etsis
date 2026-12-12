<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Access\Enum\GrantKind;
use Domain\Aid\Service\SapOutcomeLedger;
use Domain\Aid\Service\SapOutcomeService;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlSapOutcomeRepository;
use Infrastructure\Persistence\Repository\SqlStudentRecordRepository;

final class SapOutcomeFixture
{
    public SapAssessmentFixture $sap;
    public SapOutcomeLedger $ledger;
    public SapOutcomeService $service;
    public EntityId $assessment;
    public EntityId $next;
    public function __construct(
        ?SapAssessmentFixture $prepared = null,
        ?array $assessment = null,
        ?array $nextPeriod = null,
        ?\SisFixture $fixture = null
    ) {
        require_once __DIR__ . '/SapAssessmentFixture.php';
        $this->sap = $prepared ?? new SapAssessmentFixture(fixture: $fixture);
        $s = $this->sap->aid->g->sis;
        foreach ([SapOutcomeService::DECIDE, SapOutcomeService::NOTIFY] as $name) {
            $p = $s->sql->one('sis_access_permissions', ['name' => $name]);
            $this->sap->aid->g->roles->assign(
                GrantKind::UserPermission,
                $s->access->actor,
                new EntityId($p['id']),
                true
            );
        }
        $this->sap->input['outcomes'] = ['warnings_allowed' => true,
            'student_instructions' => 'Fictional institution: contact the aid office ' .
                'for recovery and appeal instructions.'];
        $this->sap->save($this->sap->policy, 1, null, $this->sap->input);
        $m = $assessment ?? $this->sap->assessment();
        $m['policy_version'] = 2;
        $this->assessment = new EntityId($this->sap->save(null, 0, $this->sap->aid->student, $m)['id']);
        $this->next = EntityId::generate();
        $s->sql->insert('sis_terms', array_replace(
            $s->sql->one('sis_terms', ['id' => $s->term->value]),
            ['id' => $this->next->value, 'code' => 'FICT.SPRING', 'starts_on' => '2027-01-05',
            'ends_on' => '2027-05-20',
            'add_drop_ends_on' => '2027-01-20'],
            $nextPeriod ?? []
        ));
        $this->ledger = new SapOutcomeLedger(
            new SqlSapOutcomeRepository($s->sql),
            \EventStoreFixture::history($s->connection->queryBuilder())
        );
        $this->service = $this->make();
    }

    public function make(?AuditTrail $audit = null): SapOutcomeService
    {
        $s = $this->sap->aid->g->sis;
        return new SapOutcomeService(
            $this->ledger,
            $this->sap->ledger,
            $this->sap->service,
            $s->admissions,
            new SqlStudentRecordRepository($s->sql),
            $s->programStatusLedger(),
            $s->access,
            $this->sap->aid->g->roles,
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock)
        );
    }

    public function decision(bool $warning = false): array
    {
        return ['kind' => 'decision', 'assessment_id' => $this->assessment->value, 'period_id' => $this->next->value,
            'warning' => $warning, 'prior_status' => 'first_evaluation', 'prior_reference' => 'FICTIONAL.PRIVATE.PRIOR',
            'periods_reviewed' => true, 'occurred_on' => '2026-12-21'];
    }

    public function save(
        ?EntityId $id,
        int $version,
        array $input,
        string $mode = 'staff',
        string $reason = 'Fictional SAP outcome review.'
    ): array {
        $student = $this->sap->aid->student;
        $r = $this->service->review($id, $version, $student, $input, $reason, $mode);
        return $this->service->confirm(
            new EntityId($r['proposal']['id']),
            $version,
            $student,
            $input,
            $reason,
            new EntityId($r['operation_id']),
            $r['review_token'],
            $mode
        );
    }

    public function advanceAssessment(int $gpa = 1900, int $policyVersion = 2): void
    {
        $s = $this->sap->aid->g->sis;
        $s->clock->time = new \DateTimeImmutable('2027-05-21T12:00:00Z');
        $m = $this->sap->assessment();
        $m['policy_version'] = $policyVersion;
        $m['term_id'] = $this->next->value;
        $m['gpa_milli'] = $gpa;
        $m['evaluated_on'] = '2027-05-21';
        $this->assessment = new EntityId($this->sap->save(null, 0, $this->sap->aid->student, $m)['id']);
        $this->next = EntityId::generate();
        $s->sql->insert('sis_terms', array_replace(
            $s->sql->one('sis_terms', ['id' => $s->term->value]),
            ['id' => $this->next->value, 'code' => 'FICT.SUMMER', 'starts_on' => '2027-06-01',
            'ends_on' => '2027-08-20',
            'add_drop_ends_on' => '2027-06-10']
        ));
    }

    public function failAssessment(): void
    {
        $m = $this->sap->assessment();
        $m['policy_version'] = 2;
        $m['gpa_milli'] = 1900;
        $r = $this->sap->service->show($this->assessment);
        $this->sap->save($this->assessment, $r['version'], $this->sap->aid->student, $m);
    }
}
