<?php

declare(strict_types=1);

namespace Tests\Unit;

use Domain\Aid\ValueObject\PellPaymentLimits;
use Domain\Aid\ValueObject\PellPriorTerms;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;

final class PellReconciliationTest extends TestCase
{
    private function pell(string $scheduled = '702500', int $divisor = 3): array
    {
        return ['leu_milli' => 500000, 'cost_review' => ['calendar' => $divisor === 3 ? 'quarter' : 'semester'],
            'scheduled_review' => ['rules' => ['edition' => 'fictional-scheduled'],
                'result' => ['scheduled_numerator' => $scheduled, 'scheduled_denominator' => '1']],
            'term_review' => ['rules' => ['edition' => 'fictional-term'], 'term_role' => 'spring',
                'result' => ['intensity_percent' => 100, 'term_divisor' => $divisor,
                    'term_numerator' => $scheduled, 'term_denominator' => (string) $divisor]]];
    }

    private function prior(array $pell, int $paid): array
    {
        return PellPriorTerms::basis($pell) + ['paid_minor' => $paid];
    }

    private function input(array $prior): array
    {
        return ['scope' => PellPriorTerms::SCOPE, 'annual_limit_percent' => 100,
            'annual_used_units' => PellPaymentLimits::percentage('66.6666'), 'year_round_qualified' => false,
            'rounding' => 'cents', 'previous_periods' => null, 'previous_paid_minor' => null,
            'current_paid_minor' => 0, 'prior_reviews' => $prior, 'reference' => 'FICTIONAL.SETTLED.HISTORY',
            'policy_reference' => 'FICTIONAL.POLICY', 'qualified' => true];
    }

    private function calculate(array $input, array $pell): array
    {
        return PellPaymentLimits::calculate($input, PellPaymentLimits::catalog(2026, PellPriorTerms::SCOPE), $pell);
    }

    private function reject(callable $action): void
    {
        try {
            $action();
        } catch (\InvalidArgumentException) {
            self::addToAssertionCount(1);
            return;
        }
        self::fail('An invalid reconciliation succeeded.');
    }

    public function testRecordedQuarterTermsContinueTheCumulativeCentSequence(): void
    {
        $pell = $this->pell();
        $result = $this->calculate($this->input([$this->prior($pell, 234167), $this->prior($pell, 234166)]), $pell);
        self::assertSame(234167, $result['additional_minor']);
        self::assertSame(2, $result['rounding_chain_periods']);
        self::assertSame(0, $result['rounding_resets']);
        self::assertSame(468333, $result['prior_observed_minor']);
    }

    public function testReducedEarlierPaymentIsNotAddedToTheCurrentTerm(): void
    {
        $pell = $this->pell();
        $input = $this->input([$this->prior($pell, 200000), $this->prior($pell, 234167)]);
        $input['annual_used_units'] = PellPaymentLimits::percentage('61.8031');
        $result = $this->calculate($input, $pell);
        self::assertSame(234166, $result['additional_minor']);
        self::assertSame(1, $result['rounding_chain_periods']);
        self::assertSame(1, $result['rounding_resets']);
    }

    public function testChangedScheduledAwardsUseTheOriginalPercentageBasisForEachPaidTerm(): void
    {
        $pell = $this->pell('600000', 2);
        $input = $this->input([$this->prior($this->pell('739500', 2), 369750)]);
        $input['annual_used_units'] = PellPaymentLimits::percentage('50');
        $result = $this->calculate($input, $pell);
        self::assertSame(300000, $result['additional_minor']);
        self::assertSame('300000', $result['sequence_remaining_numerator']);
        self::assertSame(0, $result['rounding_chain_periods']);
        $input['current_paid_minor'] = 50000;
        $input['annual_used_units'] = PellPaymentLimits::percentage('58.3334');
        $result = $this->calculate($input, $pell);
        self::assertSame(249999, $result['additional_minor']);
        self::assertSame('250000', $result['sequence_remaining_numerator']);
        self::assertSame(['annual'], $result['binding']);
    }

    public function testChangedTermRuleEditionResetsTheRoundingSequence(): void
    {
        $pell = $this->pell();
        $prior = $this->prior($pell, 234167);
        $prior['term_edition'] = 'earlier-fictional-term';
        $input = $this->input([$prior]);
        $input['annual_used_units'] = PellPaymentLimits::percentage('33.3334');
        $result = $this->calculate($input, $pell);
        self::assertSame(234167, $result['additional_minor']);
        self::assertSame(0, $result['rounding_chain_periods']);
        self::assertSame(1, $result['rounding_resets']);
    }

    public function testAnEarlierExcessRoundUpCannotBeHiddenByResettingTheSequence(): void
    {
        $pell = $this->pell();
        $pell['term_review']['result']['intensity_percent'] = 67;
        $pell['term_review']['result']['term_numerator'] = '470675';
        $input = $this->input([$this->prior($pell, 156892), $this->prior($pell, 156892)]);
        $this->reject(fn() => $this->calculate($input, $pell));
    }

    public function testOverpaymentsUnsupportedUnitsAndAggregateCountersCannotBeHiddenInRecordedSources(): void
    {
        $pell = $this->pell();
        $input = $this->input([$this->prior($pell, 234168)]);
        $this->reject(fn() => $this->calculate($input, $pell));
        $input = $this->input([$this->prior($pell, 234167)]);
        $input['rounding'] = 'whole_dollars';
        $this->reject(fn() => $this->calculate($input, $pell));
        $input = $this->input([]);
        $input['previous_periods'] = 0;
        $this->reject(fn() => $this->calculate($input, $pell));
        $input = $this->input(array_fill(0, 3, $this->prior($pell, 0)));
        $this->reject(fn() => $this->calculate($input, $pell));
    }

    public function testPriorSnapshotValidationRejectsDuplicatesOverlapsWrongOrderAndAlteredMath(): void
    {
        $basis = PellPriorTerms::basis($this->pell());
        $fall = ['id' => EntityId::generate()->value, 'version' => 1, 'event_id' => EntityId::generate()->value,
            'source_hash' => str_repeat('a', 64), 'period' => ['id' => EntityId::generate()->value,
                'code' => 'FICT.FALL', 'starts_on' => '2026-08-01', 'ends_on' => '2026-10-20'],
            'term_role' => 'fall', ...$basis, 'paid_minor' => 234167, 'reference' => 'FICTIONAL.PAYMENT'];
        $general = ['year' => 2026, 'period' => ['id' => EntityId::generate()->value,
            'starts_on' => '2027-03-01', 'ends_on' => '2027-06-20'], 'pell_review' => $this->pell()];
        PellPriorTerms::validate([$fall], $general);
        self::addToAssertionCount(1);
        $this->reject(fn() => PellPriorTerms::validate([$fall, $fall], $general));
        $bad = $fall;
        $bad['period']['ends_on'] = '2027-03-01';
        $this->reject(fn() => PellPriorTerms::validate([$bad], $general));
        $bad = $fall;
        $bad['term_numerator'] = '0';
        $this->reject(fn() => PellPriorTerms::validate([$bad], $general));
        $bad = $fall;
        $bad['period']['starts_on'] = '2025-08-01';
        $this->reject(fn() => PellPriorTerms::validate([$bad], $general));
    }
}
