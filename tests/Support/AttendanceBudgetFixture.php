<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Access\Enum\GrantKind;
use Domain\Aid\Service\AttendanceBudgetLedger;
use Domain\Aid\Service\AttendanceBudgetService;
use Domain\Aid\ValueObject\AttendanceCosts;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlAttendanceBudgetRepository;

final class AttendanceBudgetFixture
{
    public AidFixture $aid;
    public AttendanceBudgetLedger $ledger;
    public AttendanceBudgetService $service;
    public array $input;
    public EntityId $preset;
    public function __construct(?\SisFixture $fixture = null)
    {
        require_once __DIR__ . '/AidFixture.php';
        $this->aid = new AidFixture($fixture);
        $s = $this->aid->g->sis;
        foreach (
            [AttendanceBudgetService::READ, AttendanceBudgetService::MANAGE,
            AttendanceBudgetService::ASSIGN] as $duty
        ) {
            $p = $s->sql->one('sis_access_permissions', ['name' => $duty]);
            $this->aid->g->roles->assign(GrantKind::UserPermission, $s->access->actor, new EntityId($p['id']), true);
        }
        $repo = new SqlAttendanceBudgetRepository($s->sql);
        $this->ledger = new AttendanceBudgetLedger($repo, \EventStoreFixture::history($s->connection->queryBuilder()));
        $this->service = $this->make();
        $account = $repo->account($this->aid->account);
        $costs = array_fill_keys(AttendanceCosts::COMPONENTS, 0);
        $costs['tuition'] = 50000;
        $costs['housing'] = 20000;
        $costs['books'] = 5000;
        $this->input = ['name' => 'Fictional full-time fall budget', 'year' => 2026,
            'term_id' => $account['term_id'], 'currency' => 'USD', 'costs' => $costs, 'active' => true];
        $r = $this->save(null, 0, null, $this->input);
        $this->preset = new EntityId($r['id']);
    }
    public function make(?AuditTrail $audit = null): AttendanceBudgetService
    {
        $s = $this->aid->g->sis;
        return new AttendanceBudgetService(
            $this->ledger,
            $s->admissions,
            $s->accounts,
            $s->access,
            $this->aid->g->roles,
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock),
            \EventStoreFixture::history($s->connection->queryBuilder()),
            $this->needSources(),
        );
    }

    public function needSources(): \Domain\Aid\Service\TermNeedSources
    {
        $s = $this->aid->g->sis;
        return new \Domain\Aid\Service\TermNeedSources(
            new \Domain\Aid\Service\IsirLedger(
                new \Infrastructure\Persistence\Repository\SqlIsirRepository($s->sql),
                \EventStoreFixture::history($s->connection->queryBuilder())
            ),
            new \Domain\Aid\Service\IsirCoordination(new \Domain\Aid\Service\IsirLedger(
                new \Infrastructure\Persistence\Repository\SqlIsirRepository($s->sql),
                \EventStoreFixture::history($s->connection->queryBuilder())
            )),
            new \Infrastructure\Persistence\Repository\SqlStudentRecordRepository($s->sql),
            $s->programStatusLedger(),
            $s->clock
        );
    }

    public function save(
        ?EntityId $id,
        int $v,
        ?EntityId $account,
        array $input,
        string $reason = 'Fictional attendance budget decision.'
    ): array {
        $r = $this->service->review($id, $v, $account, $input, $reason);
        return $this->service->confirm(
            new EntityId($r['proposal']['id']),
            $v,
            $account,
            $input,
            $reason,
            new EntityId($r['operation_id']),
            $r['review_token']
        );
    }
    public function assignment(): array
    {
        return ['preset_id' => $this->preset->value, 'costs' => $this->input['costs'], 'active' => true,
            'adjustment_reference' => null];
    }
}
