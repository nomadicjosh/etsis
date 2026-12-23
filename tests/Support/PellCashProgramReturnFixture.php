<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Aid\Service\PellCashProgramReturnService;
use Domain\Aid\ValueObject\PellCashProgramReturnRules;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\ValueObject\AccountId;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;

final class PellCashProgramReturnFixture
{
    public PellCashRestorationFixture $bank;
    public PellCashProgramReturnService $service;

    public function __construct(?PellCashRestorationFixture $bank = null, int $restorationAmountMinor = 5000)
    {
        require_once __DIR__ . '/PellCashRestorationFixture.php';
        $this->bank = $bank ?? new PellCashRestorationFixture();
        $restoration = $this->bank->input($restorationAmountMinor);
        $s = $this->bank->f->posting->p->f->sap->sap->aid->g->sis;
        $this->bank->confirm(
            $this->bank->review($restoration),
            $restoration,
            version: $this->bank->f->ledger->load($this->bank->payment)['version'],
            position: $s->accounts->get(new AccountId($this->bank->f->posting->account->value))->playhead()
        );
        $this->service = $this->make();
    }

    public function make(?AuditTrail $audit = null): PellCashProgramReturnService
    {
        $cash = $this->bank->f;
        $s = $cash->posting->p->f->sap->sap->aid->g->sis;
        return new PellCashProgramReturnService(
            $cash->service,
            $cash->ledger,
            $s->accounts,
            $s->ledgerControl(),
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock)
        );
    }

    public function input(int $minor = 5000, string $reference = 'FICTIONAL.ACTUAL.G5.ALLOCATION.01'): array
    {
        $cash = $this->bank->f;
        $p = $cash->posting;
        $credit = $p->p->ledger->load($p->award)['definition']['financial_actions'][0];
        $input = $p->input()['cash'];
        return ['amount_minor' => $minor, 'on' => '2027-01-06', 'settled_on' => '2027-01-06', 'reference' => $reference,
            'transfer_reference' => 'FICTIONAL.ACTUAL.G5.TRACKING', 'grant_reference' => 'FICTIONAL.SCHOOL.PELL.2026',
            'asset_id' => $cash->asset->value, 'requirements_reference' => 'FICTIONAL.ACTUAL.G5.EVIDENCE',
            'qualifications' => array_fill_keys(PellCashProgramReturnRules::QUALIFICATIONS, true), 'cash' => $input,
            'allocations' => [['id' => $input['lots'][0]['id'], 'amount_minor' => $minor]],
            'credit_allocations' => [['id' => $credit['id'], 'amount_minor' => $minor]]];
    }

    public function review(?array $input = null): array
    {
        $cash = $this->bank->f;
        $p = $cash->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        return $this->service->review(
            $p->student,
            2026,
            $this->bank->payment,
            $cash->ledger->load($this->bank->payment)['version'],
            $s->accounts->get(new AccountId($p->account->value))->playhead(),
            $p->p->ledger->load($p->award)['version'],
            $input ?? $this->input(),
            'Fictional actual Pell G5 return.'
        );
    }

    public function confirm(array $review, array $input, int $version = 3, int $position = 5, int $award = 3): array
    {
        return $this->service->confirm(
            $this->bank->f->posting->student,
            2026,
            $this->bank->payment,
            $version,
            $position,
            $award,
            $input,
            'Fictional actual Pell G5 return.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
    }

    public function confirmed(array $review, array $input, int $version = 3, int $position = 5, int $award = 3): array
    {
        return $this->service->confirmed(
            $this->bank->f->posting->student,
            2026,
            $this->bank->payment,
            $version,
            $position,
            $award,
            $input,
            'Fictional actual Pell G5 return.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
    }
}
