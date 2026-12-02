<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Shared\ValueObject\EntityId;

/** Genuine coordinated term calculations; no award, payment or historical money is invented. */
final class PellPaidAllocationTermsFixture
{
    public array $sources;

    public function __construct(int $priorCredits = 12000)
    {
        require_once __DIR__ . '/PellReconciliationFixture.php';
        require_once __DIR__ . '/IsirFixture.php';
        $g = new PellReconciliationFixture($priorCredits);
        $f = $g->f;
        $input = $g->current();
        $input['pell_review']['payment_review'] = null;
        $input['pell_review']['term_review']['enrolled_credits_milli'] = 12000;
        $f->save(input: $input);
        $source = IsirFixture::source(2);
        $source['sai'] = 1000;
        $source['pell'] = ['eligible' => 'Y', 'maximum' => '', 'minimum' => '', 'iasg' => '', 'cfh' => '',
            'version' => '1'];
        $f->isir->receive($source);
        $f->decide('reviewed', 'reviewed');
        $student = $f->sap->sap->aid->student;
        $work = $f->service->yearWorklist($student, 2026);
        $input = ['year' => 2026, 'source_id' => $f->source->value, 'anchor_id' => $work['anchor_id'],
            'inventory_hash' => $work['inventory_hash'], 'reference' => 'FICTIONAL.COMPLETE.TERM.ROUNDING.INVENTORY',
            'complete_qualified' => true, 'qualified' => true];
        $review = $f->service->reviewYear($student, $input, 'Fictional actual coordinated term calculations.');
        $f->service->confirmYear(
            $student,
            $input,
            'Fictional actual coordinated term calculations.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
        $this->sources = $f->service->paidRevisionSources($student, 2026);
    }

    public function choices(array $amounts): array
    {
        $cases = $this->sources['cases'];
        usort($cases, static fn(array $a, array $b): int => $a['period']['starts_on'] <=> $b['period']['starts_on']);
        if (count($amounts) !== count($cases)) {
            throw new \LogicException('Give every actual term an explicit test choice.');
        }
        return array_map(
            static fn(array $c, int $amount): array => ['case_id' => $c['id'], 'amount_minor' => $amount],
            $cases,
            $amounts
        );
    }
}
