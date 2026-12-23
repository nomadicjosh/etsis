<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Aid\Service\PellCashProgramReturnService;
use Domain\Aid\Service\PellCashRestorationService;
use Domain\Aid\ValueObject\PellCashProgramReturnRules;
use Domain\Aid\ValueObject\PellCashRestorationRules;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\ValueObject\AccountId;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;

final class PellCashCheckVoidFixture
{
    public PellCashRestorationFixture $recovery;
    public PellCashRestorationService $service;

    public function __construct(string $method = 'check_pickup')
    {
        require_once __DIR__ . '/PellCashRestorationFixture.php';
        require_once __DIR__ . '/PellCashPaymentFixture.php';
        $cash = new PellCashPaymentFixture();
        $input = array_replace($cash->input(), ['method' => $method]);
        $payment = new EntityId($cash->confirm($cash->review($input), $input)['id']);
        $this->recovery = new PellCashRestorationFixture($cash, $payment, fail: false);
        $this->service = $this->recovery->make();
        $cash->posting->p->f->sap->sap->aid->g->sis->clock->time = new \DateTimeImmutable('2027-01-28T20:00:00Z');
    }

    public function make(?AuditTrail $audit = null): PellCashRestorationService
    {
        return $this->recovery->make($audit);
    }

    public function input(): array
    {
        return array_replace($this->recovery->input(), [
            'on' => '2027-01-28', 'unclaimed_on' => '2027-01-27', 'void_method' => 'void_unpicked',
            'policy_due_on' => null, 'reference' => 'FICTIONAL.ACTUAL.CHECK.VOID.01',
            'requirements_reference' => 'FICTIONAL.CUSTODY.CANCELLED.UNCLEARED.CHECK',
            'qualifications' => array_fill_keys(PellCashRestorationRules::VOID_QUALIFICATIONS, true),
        ]);
    }

    public function review(?array $input = null): array
    {
        $cash = $this->recovery->f;
        $s = $cash->posting->p->f->sap->sap->aid->g->sis;
        return $this->service->review(
            $cash->posting->student,
            2026,
            $this->recovery->payment,
            $cash->ledger->load($this->recovery->payment)['version'],
            $s->accounts->get(new AccountId($cash->posting->account->value))->playhead(),
            $input ?? $this->input(),
            'Fictional actual unclaimed check cancellation.',
            kind: 'void_check'
        );
    }

    public function confirm(array $review, array $input, int $version = 1, int $position = 4): array
    {
        return $this->service->confirm(
            $this->recovery->f->posting->student,
            2026,
            $this->recovery->payment,
            $version,
            $position,
            $input,
            'Fictional actual unclaimed check cancellation.',
            new EntityId($review['operation_id']),
            $review['review_token'],
            kind: 'void_check'
        );
    }

    public function confirmed(array $review, array $input, int $version = 1, int $position = 4): array
    {
        return $this->service->confirmed(
            $this->recovery->f->posting->student,
            2026,
            $this->recovery->payment,
            $version,
            $position,
            $input,
            'Fictional actual unclaimed check cancellation.',
            new EntityId($review['operation_id']),
            $review['review_token'],
            kind: 'void_check'
        );
    }

    public function programReturns(): PellCashProgramReturnService
    {
        $cash = $this->recovery->f;
        $s = $cash->posting->p->f->sap->sap->aid->g->sis;
        return new PellCashProgramReturnService(
            $cash->service,
            $cash->ledger,
            $s->accounts,
            $s->ledgerControl(),
            $s->transactions,
            $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock)
        );
    }

    public function returnInput(int $minor = 5000, string $reference = 'FICTIONAL.ACTUAL.UNCHECKED.G5.01'): array
    {
        $cash = $this->recovery->f;
        $credit = $cash->posting->p->ledger->load($cash->posting->award)['definition']['financial_actions'][0];
        $input = $cash->posting->input()['cash'];
        return ['amount_minor' => $minor, 'on' => '2027-01-28', 'settled_on' => null, 'reference' => $reference,
            'transfer_reference' => 'FICTIONAL.ACTUAL.G5.TRACKING', 'grant_reference' => 'FICTIONAL.SCHOOL.PELL.2026',
            'asset_id' => $cash->asset->value, 'requirements_reference' => 'FICTIONAL.ACTUAL.G5.EVIDENCE',
            'qualifications' => array_fill_keys(PellCashProgramReturnRules::QUALIFICATIONS, true), 'cash' => $input,
            'allocations' => [['id' => $input['lots'][0]['id'], 'amount_minor' => $minor]],
            'credit_allocations' => [['id' => $credit['id'], 'amount_minor' => $minor]]];
    }
}
