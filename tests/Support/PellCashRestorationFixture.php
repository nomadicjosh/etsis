<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Aid\Service\PellCashRestorationService;
use Domain\Aid\ValueObject\PellCashRestorationRules;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\ValueObject\AccountId;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;

final class PellCashRestorationFixture
{
    public PellCashPaymentFixture $f;
    public EntityId $payment;
    public PellCashRestorationService $service;

    public function __construct(?PellCashPaymentFixture $source = null, ?EntityId $payment = null, bool $fail = true)
    {
        require_once __DIR__ . '/PellCashPaymentFixture.php';
        $this->f = $source ?? new PellCashPaymentFixture();
        $this->payment = $payment ?? new EntityId($this->f->confirm($this->f->review(), $this->f->input())['id']);
        if (!$fail) {
            $this->service = $this->make();
            return;
        }
        $version = $this->f->ledger->load($this->payment)['version'];
        $a = ['kind' => 'failed', 'on' => '2027-01-06', 'reference' => 'FICTIONAL.BANK.REJECTION', 'qualified' => true];
        $review = $this->f->service->reviewOutcome(
            $this->f->posting->student,
            2026,
            $this->payment,
            $version,
            $a,
            'Fictional actual bank rejection.'
        );
        $this->f->service->confirmOutcome(
            $this->f->posting->student,
            2026,
            $this->payment,
            $version,
            $a,
            'Fictional actual bank rejection.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
        $this->service = $this->make();
    }

    public function make(?AuditTrail $audit = null): PellCashRestorationService
    {
        $s = $this->f->posting->p->f->sap->sap->aid->g->sis;
        return new PellCashRestorationService(
            $this->f->service,
            $this->f->ledger,
            $s->accounts,
            $s->ledgerControl(),
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock)
        );
    }

    public function input(int $minor = 5000, string $reference = 'FICTIONAL.BANK.RESTORATION.ALLOCATION.01'): array
    {
        $cash = $this->f->posting->input()['cash'];
        $original = $this->f->ledger->load($this->payment)['state']['payment']['allocations'][0]['id'];
        return ['amount_minor' => $minor, 'on' => '2027-01-06', 'reference' => $reference,
            'asset_id' => $this->f->asset->value, 'requirements_reference' => 'FICTIONAL.ACTUAL.SETTLED.BANK.FUNDS',
            'qualifications' => array_fill_keys(PellCashRestorationRules::QUALIFICATIONS, true), 'cash' => $cash,
            'allocations' => [['id' => $original, 'amount_minor' => $minor]],
            'reinstated' => [['id' => $original, 'amount_minor' => $minor]]];
    }

    public function review(?array $input = null): array
    {
        $s = $this->f->posting->p->f->sap->sap->aid->g->sis;
        return $this->service->review(
            $this->f->posting->student,
            2026,
            $this->payment,
            $this->f->ledger->load($this->payment)['version'],
            $s->accounts->get(new AccountId($this->f->posting->account->value))->playhead(),
            $input ?? $this->input(),
            'Fictional actually restored bank funds.'
        );
    }

    public function confirm(array $review, array $input, int $version = 2, int $position = 4): array
    {
        return $this->service->confirm(
            $this->f->posting->student,
            2026,
            $this->payment,
            $version,
            $position,
            $input,
            'Fictional actually restored bank funds.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
    }

    public function confirmed(array $review, array $input, int $version = 2, int $position = 4): array
    {
        return $this->service->confirmed(
            $this->f->posting->student,
            2026,
            $this->payment,
            $version,
            $position,
            $input,
            'Fictional actually restored bank funds.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
    }
}
