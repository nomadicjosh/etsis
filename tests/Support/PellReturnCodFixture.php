<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Aid\Service\PellDisbursementSources;
use Domain\Aid\Service\PellFederalFence;
use Domain\Aid\Service\PellReturnCodService;
use Domain\Aid\ValueObject\PellReturnCodRules;
use Domain\Finance\ValueObject\AccountId;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;

final class PellReturnCodFixture
{
    public PellDisbursementReportFixture $reports;
    public PellCashProgramReturnFixture $returns;
    public PellReturnCodService $service;
    public EntityId $returnId;
    public array $returnIds;
    public ?EntityId $accepted = null;
    public ?EntityId $initialReport = null;

    public function __construct(
        bool $settled = true,
        bool $split = false,
        bool $reported = true,
        bool $zeroNet = false,
        bool $awaitingCorrection = false
    ) {
        require_once __DIR__ . '/PellDisbursementReportFixture.php';
        require_once __DIR__ . '/PellCashPaymentFixture.php';
        require_once __DIR__ . '/PellCashRestorationFixture.php';
        require_once __DIR__ . '/PellCashProgramReturnFixture.php';
        $this->reports = new PellDisbursementReportFixture($zeroNet ? 0 : 10000);
        $f = $this->reports;
        $p = $f->posting;
        $first = null;
        if ($reported) {
            $facts = $f->facts();
            $version = $p->p->ledger->load($p->award)['version'];
            $first = new EntityId($f->confirm($f->review($facts), $facts, $version)['id']);
            $this->initialReport = $first;
            if ($awaitingCorrection) {
                $f->exchange->action($first, 1, ['kind' => 'handoff', 'qualified' => true]);
            } else {
                $f->respond($first);
            }
        }
        $cash = new PellCashPaymentFixture($p);
        $amount = $zeroNet ? 20000 : 10000;
        $input = $cash->input($amount);
        $version = $p->p->ledger->load($p->award)['version'];
        $paid = $cash->confirm(
            $cash->review($input),
            $input,
            version: $version,
            position: $f->exchange->f->sis->accounts->get(new AccountId($p->account->value))->playhead()
        );
        $bank = new PellCashRestorationFixture($cash, new EntityId($paid['id']));
        $this->returns = new PellCashProgramReturnFixture($bank, $amount);
        foreach ($split ? [intdiv($amount, 2), intdiv($amount, 2)] : [$amount] as $index => $minor) {
            $input = $this->returns->input($minor, 'FICTIONAL.ACTUAL.G5.RETURN.' . $index);
            if (!$settled) {
                $input['settled_on'] = null;
            }
            $version = $p->p->ledger->load($p->award)['version'];
            $root = $cash->ledger->load($bank->payment);
            $position = $f->exchange->f->sis->accounts->get(new AccountId($p->account->value))->playhead();
            $this->returns->confirm(
                $this->returns->review($input),
                $input,
                version: $root['version'],
                position: $position,
                award: $version
            );
        }
        $this->returnIds = array_map(
            static fn(array $a): EntityId => new EntityId($a['movement_id']),
            $cash->ledger->load($bank->payment)['state']['program_returns']
        );
        $this->returnId = $this->returnIds[0];
        $f->exchange->f->sis->clock->time = $f->exchange->f->sis->clock->time->modify('+1 second');
        if ($reported && !$awaitingCorrection) {
            $facts = $f->facts($first->value);
            $version = $p->p->ledger->load($p->award)['version'];
            $this->accepted = new EntityId($f->confirm($f->review($facts), $facts, $version)['id']);
            $f->respond($this->accepted, previous: 1);
        }
        $this->service = $this->make();
    }

    public function make(?AuditTrail $audit = null): PellReturnCodService
    {
        $f = $this->reports->exchange;
        $s = $f->f->sis;
        $cash = $this->returns->bank->f;
        return new PellReturnCodService(
            $cash->service,
            $cash->ledger,
            new PellFederalFence($f->f->ledger),
            new PellDisbursementSources($s->accounts, $s->ledgerControl(), $cash->ledger),
            $f->f->pell->f->sap->sap->aid->g->roles,
            $s->access,
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock)
        );
    }

    public function input(): array
    {
        return ['return_id' => $this->returnId->value, 'report_ids' => [$this->accepted->value],
            'reference' => 'FICTIONAL.ACTUAL.PROGRAM.RETURN.COD.RECONCILIATION',
            'qualifications' => array_fill_keys(PellReturnCodRules::FLAGS, true)];
    }

    public function context(): array
    {
        return $this->service->context(
            $this->reports->posting->student,
            2026,
            $this->returns->bank->payment,
            $this->returnId
        );
    }

    public function review(
        #[\SensitiveParameter] ?array $input = null,
        #[\SensitiveParameter] ?array $context = null
    ): array {
        $c = $context ?? $this->context();
        return $this->service->review(
            $this->reports->posting->student,
            2026,
            $this->returns->bank->payment,
            $c['version'],
            $c['account_version'],
            $c['award_version'],
            $input ?? $this->input(),
            'Fictional actual COD return reconciliation.'
        );
    }

    public function confirm(
        #[\SensitiveParameter] array $review,
        #[\SensitiveParameter] array $context,
        #[\SensitiveParameter] ?array $input = null
    ): array {
        return $this->service->confirm(
            $this->reports->posting->student,
            2026,
            $this->returns->bank->payment,
            $context['version'],
            $context['account_version'],
            $context['award_version'],
            $input ?? $this->input(),
            'Fictional actual COD return reconciliation.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
    }

    public function confirmed(
        #[\SensitiveParameter] array $review,
        #[\SensitiveParameter] array $context,
        #[\SensitiveParameter] ?array $input = null
    ): array {
        return $this->service->confirmed(
            $this->reports->posting->student,
            2026,
            $this->returns->bank->payment,
            $context['version'],
            $context['account_version'],
            $context['award_version'],
            $input ?? $this->input(),
            'Fictional actual COD return reconciliation.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
    }
}
