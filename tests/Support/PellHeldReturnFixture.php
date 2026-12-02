<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Aid\Service\PellCashSources;
use Domain\Aid\Service\PellPaidAllocationService;
use Domain\Aid\ValueObject\PellHeldReturnRules;
use Domain\Aid\ValueObject\PellPaidAllocationRules;
use Domain\Finance\ValueObject\AccountId;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;

/** Genuine recorded credits/recalculation/allocation; no recipient payment or bank return is fabricated. */
final class PellHeldReturnFixture
{
    public PellPaidRevisionFixture $revision;

    public function __construct(
        bool $zero = false,
        int $approved = 319750,
        int $charge = 10000,
        ?PellPostingFixture $posted = null
    ) {
        require_once __DIR__ . '/PellPaidRevisionFixture.php';
        require_once __DIR__ . '/PellPostingFixture.php';
        $posting = $posted ?? new PellPostingFixture(chargeMinor: $charge);
        if ($posted === null) {
            $posting->save(350000);
        }
        $this->revision = new PellPaidRevisionFixture($zero, posted: $posting);
        $f = $this->revision;
        $context = $f->context();
        $input = $f->input($context);
        $f->confirm($f->review($input, $context['version']), $input, $context['version']);
        $s = $posting->p->f->sap->sap->aid->g->sis;
        $service = new PellPaidAllocationService(
            $f->service,
            $posting->p->ledger,
            $s->transactions,
            $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock)
        );
        $c = $service->context($posting->student, 2026);
        $input = ['context_id' => $c['context_id'], 'source_token' => $c['source_token'],
            'revision_id' => $c['revision']['id'], 'effective_on' => '2027-01-06', 'periods' => [
                ['case_id' => $posting->p->caseId->value, 'amount_minor' => $zero ? 0 : $approved],
            ], 'external' => ['observed_on' => '2027-01-06', 'annual_scope' => 'other_schools_current_award_year',
                'lifetime_scope' => 'excluding_this_school_current_award_year', 'annual_used_units' => 0,
                'lifetime_used_units' => 0, 'annual_limit_percent' => 100, 'year_round_qualified' => false,
                'rounding' => 'cents', 'reference' => 'FICTIONAL.HELD.EXTERNAL.INVENTORY'],
            'reference' => 'FICTIONAL.HELD.REVISED.ALLOCATION',
            ...array_fill_keys(PellPaidAllocationRules::FLAGS, true)];
        $review = $service->review($posting->student, 2026, $c['version'], $input, 'Fictional revised allocation.');
        $service->confirm(
            $posting->student,
            2026,
            $c['version'],
            $input,
            'Fictional revised allocation.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
    }

    public function sources(): array
    {
        $p = $this->revision->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $c = $s->transactions->run(fn(): array => $this->revision->service->paidAllocationSources($p->student, 2026));
        $account = $s->accounts->get(new AccountId($p->account->value));
        return ['definition' => $c['root']['definition'], 'financial' => $c['basis']['financial']['items'],
            'cash' => PellCashSources::input(
                $account,
                $p->input()['cash'],
                $c['root']['definition']['periods'][0],
                '2027-01-06'
            )];
    }

    public function arguments(int $minor = 30250): array
    {
        $sources = $this->sources();
        $amount = $minor;
        $lots = [];
        foreach ($sources['cash']['lots'] as $lot) {
            $used = min($amount, $lot['outstanding_minor']);
            if ($used > 0) {
                $lots[] = ['id' => $lot['id'], 'amount_minor' => $used];
                $amount -= $used;
            }
        }
        return [...$sources, 'sourceId' => $this->revision->posting->p->caseId->value,
            'credits' => [['id' => $sources['definition']['financial_actions'][0]['id'], 'amount_minor' => $minor]],
            'lots' => $lots, 'rules' => PellHeldReturnRules::catalog(2026)];
    }
}
