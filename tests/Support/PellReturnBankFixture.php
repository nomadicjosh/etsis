<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Aid\Service\PellReturnBankService;
use Domain\Aid\ValueObject\PellReturnBankRules;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\ValueObject\AccountId;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;

final class PellReturnBankFixture
{
    public PellCashProgramReturnFixture $returns;
    public PellReturnBankService $service;
    public string $returnId;

    public function __construct()
    {
        require_once __DIR__ . '/PellCashProgramReturnFixture.php';
        $this->returns = new PellCashProgramReturnFixture();
        $input = $this->returns->input();
        $input['settled_on'] = null;
        $saved = $this->returns->confirm($this->returns->review($input), $input);
        $cash = $this->returns->bank->f;
        $this->returnId =
        $cash->ledger->load($this->returns->bank->payment)['state']['program_returns'][0]['movement_id'];
        $cash->posting->p->f->sap->sap->aid->g->sis->clock->time = new \DateTimeImmutable('2027-01-09T20:00:00Z');
        $this->service = $this->make();
    }

    public function make(?AuditTrail $audit = null): PellReturnBankService
    {
        $cash = $this->returns->bank->f;
        $s = $cash->posting->p->f->sap->sap->aid->g->sis;
        return new PellReturnBankService(
            $cash->service,
            $cash->ledger,
            $s->journalRepository(),
            $s->ledgerControl(),
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock)
        );
    }

    public function input(string $kind, int $minor = 5000, ?string $reference = null, ?string $attempt = null): array
    {
        $cash = $this->returns->bank->f;
        $input = ['kind' => $kind, 'return_id' => $this->returnId,
            'attempt_id' => $kind === 'return_bank_retry' ? null : ($attempt ?? $this->returnId),
            'on' => '2027-01-07', 'reference' => $reference ?? 'FICTIONAL.BANK.' . strtoupper($kind),
            'qualifications' => array_fill_keys(PellReturnBankRules::flags($kind), true)];
        if (PellReturnBankRules::financial($kind)) {
            $root = $cash->ledger->load($this->returns->bank->payment)['state'];
            $credit = $root['program_returns'][0]['credit_allocations'][0]['id'];
            $input += ['amount_minor' => $minor, 'asset_id' => $cash->asset->value,
                'requirements_reference' => 'FICTIONAL.ACTUAL.COMPLETE.BANK.INVENTORY',
                'allocations' => [['credit_id' => $credit, 'amount_minor' => $minor]]];
            if ($kind === 'return_bank_recovered') {
                $input['method'] = 'bank_return';
            } else {
                $input['on'] = '2027-01-08';
                $input['transfer_reference'] = 'FICTIONAL.ACTUAL.G5.RETRY.TRACKING';
                $bank = PellReturnBankRules::timeline($root)[$this->returnId];
                $input['allocations'][0]['recovery_id'] = array_key_first($bank['recoveries']);
            }
        }
        return $input;
    }

    public function review(#[\SensitiveParameter] array $input): array
    {
        $cash = $this->returns->bank->f;
        $p = $cash->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $financial = PellReturnBankRules::financial($input['kind']);
        return $this->service->review(
            $p->student,
            2026,
            $this->returns->bank->payment,
            $cash->ledger->load($this->returns->bank->payment)['version'],
            $financial ? $s->accounts->get(new AccountId($p->account->value))->playhead() : null,
            $financial ? $p->p->ledger->load($p->award)['version'] : null,
            $input,
            'Fictional actual G5 bank outcome.'
        );
    }

    public function confirm(
        #[\SensitiveParameter] array $review,
        #[\SensitiveParameter] array $input,
        int $version
    ): array {
        $cash = $this->returns->bank->f;
        $p = $cash->posting;
        return $this->service->confirm(
            $p->student,
            2026,
            $this->returns->bank->payment,
            $version,
            PellReturnBankRules::financial($input['kind']) ? 6 : null,
            PellReturnBankRules::financial($input['kind']) ? 3 : null,
            $input,
            'Fictional actual G5 bank outcome.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
    }

    public function confirmed(
        #[\SensitiveParameter] array $review,
        #[\SensitiveParameter] array $input,
        int $version
    ): array {
        $cash = $this->returns->bank->f;
        $p = $cash->posting;
        return $this->service->confirmed(
            $p->student,
            2026,
            $this->returns->bank->payment,
            $version,
            PellReturnBankRules::financial($input['kind']) ? 6 : null,
            PellReturnBankRules::financial($input['kind']) ? 3 : null,
            $input,
            'Fictional actual G5 bank outcome.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
    }
}
