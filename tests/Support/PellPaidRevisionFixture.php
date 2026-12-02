<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Aid\Service\PellCashPaymentLedger;
use Domain\Aid\Service\PellDisbursementSources;
use Domain\Aid\Service\PellFederalFence;
use Domain\Aid\Service\PellPaidRevisionService;
use Domain\Aid\ValueObject\PellPaidRevisionRules;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;

final class PellPaidRevisionFixture
{
    public PellPostingFixture $posting;
    public PellPaidRevisionService $service;

    public function __construct(bool $zero = false, int $credit = 350000, ?PellPostingFixture $posted = null)
    {
        require_once __DIR__ . '/PellPostingFixture.php';
        require_once __DIR__ . '/IsirFixture.php';
        $this->posting = $posted ?? new PellPostingFixture();
        if ($posted === null) {
            $this->posting->save($credit);
        }
        $this->recalculate($zero);
        $this->service = $this->make();
    }

    public function recalculate(bool $zero = false, int $number = 2, bool $maximum = false): void
    {
        $f = $this->posting->p->f;
        $source = IsirFixture::source($number);
        $source['sai'] = $zero ? 20000 : ($maximum ? 0 : 1000);
        $source['pell'] = ['eligible' => $zero ? '' : 'Y', 'maximum' => $maximum ? '1' : '',
            'minimum' => '', 'iasg' => '', 'cfh' => '', 'version' => '1'];
        $f->isir->receive($source);
        $f->decide('reviewed', 'reviewed');
        $student = $this->posting->student;
        $work = $f->service->yearWorklist($student, 2026);
        $input = ['year' => 2026, 'source_id' => $f->source->value, 'anchor_id' => $work['anchor_id'],
            'inventory_hash' => $work['inventory_hash'], 'reference' => 'FICTIONAL.REVISED.ANNUAL.CALCULATION',
            'complete_qualified' => true, 'qualified' => true];
        $review = $f->service->reviewYear($student, $input, 'Fictional actual revised annual calculation.');
        $f->service->confirmYear(
            $student,
            $input,
            'Fictional actual revised annual calculation.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
    }

    public function make(?AuditTrail $audit = null): PellPaidRevisionService
    {
        $p = $this->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $payments = new PellCashPaymentLedger(\EventStoreFixture::history($s->connection->queryBuilder()));
        $exchanges = new \Domain\Aid\Service\FederalExchangeLedger(
            new \Infrastructure\Persistence\Repository\SqlFederalExchangeRepository($s->sql),
            \EventStoreFixture::history($s->connection->queryBuilder())
        );
        return new PellPaidRevisionService(
            $p->p->ledger,
            $p->p->service,
            $p->p->f->service,
            new PellDisbursementSources($s->accounts, $s->ledgerControl(), $payments),
            new PellFederalFence($exchanges),
            $s->ledgerControl(),
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock)
        );
    }

    public function context(): array
    {
        return $this->service->context($this->posting->student, 2026);
    }

    public function input(?array $context = null): array
    {
        $c = $context ?? $this->context();
        return ['context_id' => $c['context_id'], 'source_token' => $c['source_token'],
            'effective_on' => '2027-01-06', 'reference' => 'FICTIONAL.PAID.REVISION.DECISION',
            ...array_fill_keys(PellPaidRevisionRules::FLAGS, true)];
    }

    public function review(array $input, int $version): array
    {
        return $this->service->review(
            $this->posting->student,
            2026,
            $version,
            $input,
            'Fictional revised paid-award calculation and required follow-up.'
        );
    }

    public function confirm(array $review, array $input, int $version): array
    {
        return $this->service->confirm(
            $this->posting->student,
            2026,
            $version,
            $input,
            'Fictional revised paid-award calculation and required follow-up.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
    }
}
