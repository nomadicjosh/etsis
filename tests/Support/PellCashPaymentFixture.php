<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Aid\Service\PellCashPaymentLedger;
use Domain\Aid\Service\PellRecipientCashService;
use Domain\Aid\ValueObject\PellCashPaymentRules;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\ValueObject\AccountId;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlPellPostingChoices;
use Infrastructure\Persistence\Repository\SqlStudentRecordRepository;

final class PellCashPaymentFixture
{
    public PellPostingFixture $posting;
    public PellCashPaymentLedger $ledger;
    public PellRecipientCashService $service;
    public EntityId $asset;

    public function __construct(?PellPostingFixture $posted = null)
    {
        require_once __DIR__ . '/PellPostingFixture.php';
        $this->posting = $posted ?? new PellPostingFixture();
        if ($posted === null) {
            $this->posting->save(20000);
        }
        $a = $this->posting->p->f->sap->sap->aid;
        $s = $a->g->sis;
        $this->asset = $a->g->ledger->addAccount('PELL.CASH', 'Fictional institution recipient cash', 'USD', 'asset');
        $this->ledger = new PellCashPaymentLedger(\EventStoreFixture::history($s->connection->queryBuilder()));
        $this->service = $this->make();
    }

    public function make(?AuditTrail $audit = null): PellRecipientCashService
    {
        $p = $this->posting;
        $a = $p->p->f->sap->sap->aid;
        $s = $a->g->sis;
        return new PellRecipientCashService(
            $p->p->ledger,
            $p->p->service,
            $this->ledger,
            new SqlPellPostingChoices($s->sql),
            $s->accounts,
            $s->ledgerControl(),
            $s->admissions,
            new SqlStudentRecordRepository($s->sql),
            $a->g->roles,
            $s->access,
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock),
            new \Domain\Aid\Service\PellFederalFence(new \Domain\Aid\Service\FederalExchangeLedger(
                new \Infrastructure\Persistence\Repository\SqlFederalExchangeRepository($s->sql),
                \EventStoreFixture::history($s->connection->queryBuilder())
            ))
        );
    }

    public function input(int $minor = 5000, string $reference = 'FICTIONAL.CASH.ALLOCATION.01'): array
    {
        $p = $this->posting;
        $cash = $p->input()['cash'];
        return ['reissue' => null, 'source_id' => $p->p->caseId->value, 'amount_minor' => $minor, 'method' => 'eft',
            'asset_id' => $this->asset->value, 'reference' => $reference,
            'requirements_reference' => 'FICTIONAL.ACTUAL.STUDENT.PAYMENT.REQUIREMENTS',
            'qualifications' => array_fill_keys(PellCashPaymentRules::QUALIFICATIONS, true), 'cash' => $cash,
            'allocations' => [['id' => $cash['lots'][0]['id'], 'amount_minor' => $minor]]];
    }

    public function review(?array $input = null): array
    {
        $p = $this->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        return $this->service->review(
            $p->student,
            2026,
            $p->p->ledger->load($p->award)['version'],
            $s->accounts->get(new AccountId($p->account->value))->playhead(),
            $input ?? $this->input(),
            'Fictional actual institution payment to the student.'
        );
    }

    public function confirm(array $review, array $input, int $version = 2, int $position = 3): array
    {
        return $this->service->confirm(
            $this->posting->student,
            2026,
            $version,
            $position,
            $input,
            'Fictional actual institution payment to the student.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
    }

    public function confirmed(array $review, array $input, int $version = 2, int $position = 3): array
    {
        return $this->service->confirmed(
            $this->posting->student,
            2026,
            $version,
            $position,
            $input,
            'Fictional actual institution payment to the student.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
    }
}
