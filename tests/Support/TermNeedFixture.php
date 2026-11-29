<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Access\Enum\GrantKind;
use Domain\Aid\Service\IsirAuthority;
use Domain\Aid\Service\IsirCoordination;
use Domain\Aid\Service\IsirLedger;
use Domain\Aid\Service\IsirService;
use Domain\Aid\ValueObject\IsirSchema;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlIsirRepository;

final class TermNeedFixture
{
    public AttendanceBudgetFixture $cost;
    public IsirLedger $ledger;
    public IsirService $isir;
    public EntityId $source;
    public EntityId $pursuit;

    public function __construct()
    {
        require_once __DIR__ . '/AttendanceBudgetFixture.php';
        require_once __DIR__ . '/IsirFixture.php';
        $this->cost = new AttendanceBudgetFixture();
        $s = $this->cost->aid->g->sis;
        foreach ([IsirService::READ, IsirService::IMPORT, IsirService::REVIEW] as $duty) {
            $permission = $s->sql->one('sis_access_permissions', ['name' => $duty]);
            $this->cost->aid->g->roles->assign(
                GrantKind::UserPermission,
                $s->access->actor,
                new EntityId($permission['id']),
                true
            );
        }
        $this->ledger = new IsirLedger(
            new SqlIsirRepository($s->sql),
            \EventStoreFixture::history($s->connection->queryBuilder())
        );
        $this->isir = new IsirService(
            $this->ledger,
            $s->admissions,
            new IsirAuthority($s->access, $this->cost->aid->g->roles),
            $s->transactions,
            $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock),
            new IsirCoordination($this->ledger)
        );
        $this->source = IsirSchema::id(IsirFixture::source());
        $this->isir->receive(IsirFixture::source());
        $student = $s->admissions->student($this->cost->aid->student);
        $person = $s->admissions->person($student->personId);
        $this->decide('matched', $person->institutionalId->value);
        $this->decide('reviewed', 'reviewed');
        $this->pursuit = new EntityId($s->sql->rows(
            'sis_student_programs',
            ['student_id' => $student->id->value],
            1
        )[0]['id']);
    }

    public function decide(string $action, string $choice): void
    {
        $v = $this->ledger->load($this->source)['version'];
        $reason = 'Fictional actual ISIR review.';
        $r = $this->isir->review($this->source, $v, $action, $choice, $reason, $action === 'matched');
        $this->isir->confirm(
            $this->source,
            $v,
            $action,
            $choice,
            $reason,
            new EntityId($r['operation_id']),
            $r['review_token'],
            $action === 'matched'
        );
    }

    public function assignment(): array
    {
        return $this->cost->assignment() + ['need_review' => ['pursuit_id' => $this->pursuit->value,
            'source_id' => $this->source->value, 'funding_program' => 'direct_subsidized',
            'assistance' => [['label' => 'Fictional expected scholarship', 'minor' => 20000]],
            'coa_reference' => 'FICTIONAL.PRIVATE.COA.QUALIFIED',
            'assistance_reference' => 'FICTIONAL.PRIVATE.ALL.ASSISTANCE', 'qualified' => true]];
    }

    public function save(?EntityId $id = null, int $version = 0, ?array $input = null): array
    {
        return $this->cost->save($id, $version, $this->cost->aid->account, $input ?? $this->assignment());
    }
}
