<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Access\Enum\GrantKind;
use Domain\Aid\Service\SapAssessmentLedger;
use Domain\Aid\Service\SapAssessmentService;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlSapAssessmentRepository;
use Infrastructure\Persistence\Repository\SqlStudentRecordRepository;

final class SapAssessmentFixture
{
    public AidFixture $aid;
    public SapAssessmentLedger $ledger;
    public SapAssessmentService $service;
    public array $input;
    public EntityId $policy;
    public EntityId $pursuit;
    public function __construct(?\DateTimeImmutable $now = null, ?\SisFixture $fixture = null)
    {
        require_once __DIR__ . '/AidFixture.php';
        $this->aid = new AidFixture($fixture);
        $s = $this->aid->g->sis;
        $s->clock->time = $now ?? new \DateTimeImmutable('2026-12-21T12:00:00Z');
        foreach ([SapAssessmentService::READ, SapAssessmentService::MANAGE, SapAssessmentService::EVALUATE] as $name) {
            $p = $s->sql->one('sis_access_permissions', ['name' => $name]);
            $this->aid->g->roles->assign(GrantKind::UserPermission, $s->access->actor, new EntityId($p['id']), true);
        }
        $a = $s->sql->rows('sis_student_programs', ['student_id' => $this->aid->student->value], 1)[0];
        $this->pursuit = new EntityId($a['id']);
        $this->ledger = new SapAssessmentLedger(
            new SqlSapAssessmentRepository($s->sql),
            \EventStoreFixture::history($s->connection->queryBuilder())
        );
        $this->service = $this->make();
        $this->input = ['name' => 'Fictional undergraduate SAP', 'program_id' => $a['program_id'],
            'level' => 'undergraduate', 'unit' => 'semester', 'program_length_milli' => 120000,
            'minimum_gpa_milli' => 2000, 'pace_numerator' => 2, 'pace_denominator' => 3,
            'maximum_numerator' => 3, 'maximum_denominator' => 2, 'frequency' => 'payment_period',
            'policy_reference' => 'FICTIONAL.PRIVATE.POLICY', 'active' => true];
        $this->policy = new EntityId($this->save(null, 0, null, $this->input)['id']);
    }
    public function make(?AuditTrail $audit = null): SapAssessmentService
    {
        $s = $this->aid->g->sis;
        return new SapAssessmentService(
            $this->ledger,
            $s->admissions,
            new SqlStudentRecordRepository($s->sql),
            $s->programStatusLedger(),
            $s->access,
            $this->aid->g->roles,
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock),
            new \Domain\Aid\Service\SapCourseworkService(
                $s->inputVerifier(),
                $s->workPursuits(),
                new SqlSapAssessmentRepository($s->sql),
                $s->gradingScales(),
                new \Domain\Gradebook\Service\RetainedGradingReader(
                    \EventStoreFixture::history($s->connection->queryBuilder())
                ),
                $s->clock,
                new SqlStudentRecordRepository($s->sql)
            ),
            new \Domain\Aid\Service\SapPolicySelector($this->ledger, new \Domain\Aid\Service\SapApplicability(
                new \Infrastructure\Persistence\Repository\SqlAcademicCalendarRepository($s->sql),
                $s->programStatusLedger(),
                new \Domain\Student\Service\LoadDeterminationLedger(
                    new \Infrastructure\Persistence\Repository\SqlLoadDeterminationRepository($s->sql),
                    \EventStoreFixture::history($s->connection->queryBuilder())
                ),
                new \Infrastructure\Persistence\Repository\SqlLoadDeterminationRepository($s->sql),
                $s->clock
            ))
        );
    }
    public function save(
        ?EntityId $id,
        int $version,
        ?EntityId $student,
        array $input,
        string $reason = 'Fictional SAP review.'
    ): array {
        $r = $this->service->review($id, $version, $student, $input, $reason);
        return $this->service->confirm(
            new EntityId($r['proposal']['id']),
            $version,
            $student,
            $input,
            $reason,
            new EntityId($r['operation_id']),
            $r['review_token']
        );
    }
    public function assessment(): array
    {
        return ['pursuit_id' => $this->pursuit->value, 'term_id' => $this->aid->g->sis->term->value,
            'voided' => false, 'policy_id' => $this->policy->value, 'policy_version' => 1,
            'attempted_milli' => 30000, 'completed_milli' => 20000, 'remaining_milli' => 100000,
            'gpa_milli' => 2000, 'evidence_reference' => 'FICTIONAL.PRIVATE.REVIEW',
            'complete_review' => true, 'evaluated_on' => '2026-12-21'];
    }
}
