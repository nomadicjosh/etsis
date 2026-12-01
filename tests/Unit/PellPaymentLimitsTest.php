<?php

declare(strict_types=1);

namespace Tests\Unit;

use Domain\Aid\ValueObject\PellPaymentLimits;
use PHPUnit\Framework\TestCase;

final class PellPaymentLimitsTest extends TestCase
{
    private function input(): array
    {
        return ['scope' => 'settled_constant_formula_one', 'annual_limit_percent' => 100,
            'annual_used_units' => 0, 'year_round_qualified' => false, 'rounding' => 'cents',
            'previous_periods' => 0, 'previous_paid_minor' => 0, 'current_paid_minor' => 0,
            'reference' => 'FICTIONAL.PAYMENTS', 'policy_reference' => 'FICTIONAL.POLICY', 'qualified' => true];
    }

    private function pell(int $divisor = 2, string $scheduled = '739500', string $denominator = '1'): array
    {
        return ['leu_milli' => 500000,
            'scheduled_review' => ['result' => ['scheduled_numerator' => $scheduled,
                'scheduled_denominator' => $denominator, 'scheduled_display_minor' => 99999999]],
            'term_review' => ['term_role' => 'spring', 'result' => [
                'term_numerator' => $scheduled, 'term_denominator' => (string) ((int) $denominator * $divisor),
                'term_divisor' => $divisor, 'term_display_minor' => 99999999]]];
    }

    private function calculate(array $input, ?array $pell = null): array
    {
        return PellPaymentLimits::calculate($input, PellPaymentLimits::catalog(2026), $pell ?? $this->pell());
    }

    private function reject(callable $action): void
    {
        try {
            $action();
        } catch (\InvalidArgumentException) {
            self::addToAssertionCount(1);
            return;
        }
        self::fail('Invalid payment-limit inputs succeeded.');
    }

    public function testAZeroScheduledBasisCannotProduceAPaymentCeiling(): void
    {
        $this->reject(fn() => $this->calculate($this->input(), $this->pell(scheduled: '0')));
    }

    public function testActualPercentagePreservesSevenDecimalsAndRejectsRoundingOrNondecimalInput(): void
    {
        self::assertSame(999999999, PellPaymentLimits::percentage('99.9999999'));
        self::assertSame(1000000000, PellPaymentLimits::percentage('100'));
        foreach (['1e2', '01', '99.99999999', '-1', '100%', ' 100'] as $bad) {
            $this->reject(fn() => PellPaymentLimits::percentage($bad));
        }
        $this->reject(fn() => PellPaymentLimits::catalog(2027));
    }

    public function testAnnualHeadroomAlreadyIncludesCurrentPaymentsAndIsNotSubtractedTwice(): void
    {
        $input = array_replace($this->input(), ['annual_used_units' => PellPaymentLimits::percentage('90'),
            'current_paid_minor' => 10000]);
        $result = $this->calculate($input);
        self::assertSame(73950, $result['additional_minor']);
        self::assertSame(['annual'], $result['binding']);
        self::assertSame(359750, $result['remaining_term_minor']);
        $input['annual_used_units'] = PellPaymentLimits::percentage('100');
        self::assertSame(0, $this->calculate($input)['additional_minor']);
    }

    public function testLifetimeAndFractionalAnnualCapsAlwaysRoundDownAtTheSelectedPaymentUnit(): void
    {
        $pell = $this->pell();
        $pell['leu_milli'] = 599999;
        $result = $this->calculate($this->input(), $pell);
        self::assertSame(7, $result['additional_minor']);
        self::assertSame('1479', $result['lifetime_remaining_numerator']);
        self::assertSame('200', $result['lifetime_remaining_denominator']);
        self::assertSame(['lifetime'], $result['binding']);
        self::assertSame(0, $this->calculate(array_replace($this->input(), ['rounding' => 'whole_dollars']), $pell)
            ['additional_minor']);
        self::assertSame(0, $this->calculate(array_replace($this->input(), [
            'annual_used_units' => PellPaymentLimits::percentage('99.9999999'),
        ]))['additional_minor']);
    }

    public function testYearRoundCeilingRequiresItsSeparateQualificationAndActualRemainingPercentages(): void
    {
        $input = array_replace($this->input(), ['annual_limit_percent' => 150, 'year_round_qualified' => true,
            'annual_used_units' => PellPaymentLimits::percentage('125')]);
        $pell = $this->pell();
        $pell['leu_milli'] = 575000;
        $result = $this->calculate($input, $pell);
        self::assertSame(184875, $result['additional_minor']);
        self::assertSame(['annual', 'lifetime'], $result['binding']);
        $input['year_round_qualified'] = false;
        $this->reject(fn() => $this->calculate($input, $pell));
        $input['annual_limit_percent'] = 100;
        $this->reject(fn() => $this->calculate($input, $pell));
    }

    public function testQuarterCumulativeCentsAndDollarsReconcileToTheExactScheduledAward(): void
    {
        foreach (
            ['cents' => [234167, 234166, 234167], 'whole_dollars' => [234200, 234100, 234200]] as $mode => $expected
        ) {
            $paid = 0;
            foreach ($expected as $previous => $amount) {
                $used = match ($previous) {
                    0 => '0',
                    1 => $mode === 'cents' ? '33.3334' : '33.3381',
                    2 => $mode === 'cents' ? '66.6666' : '66.6619',
                };
                $result = $this->calculate(array_replace($this->input(), [
                    'rounding' => $mode, 'previous_periods' => $previous, 'previous_paid_minor' => $paid,
                    'annual_used_units' => PellPaymentLimits::percentage($used),
                ]), $this->pell(3, '702500'));
                self::assertSame($amount, $result['additional_minor']);
                $paid += $amount;
            }
            self::assertSame(702500, $paid);
        }
    }

    public function testSemesterWholeDollarsAndCurrentTermPaymentsCannotDuplicateRoundingOrEntitlement(): void
    {
        $input = array_replace($this->input(), ['rounding' => 'whole_dollars']);
        self::assertSame(351300, $this->calculate($input, $this->pell(2, '702500'))['additional_minor']);
        $input = array_replace($input, ['previous_periods' => 1, 'previous_paid_minor' => 351300,
            'annual_used_units' => PellPaymentLimits::percentage('50.0071')]);
        self::assertSame(351200, $this->calculate($input, $this->pell(2, '702500'))['additional_minor']);
        $input['current_paid_minor'] = 351200;
        $input['annual_used_units'] = PellPaymentLimits::percentage('100');
        self::assertSame(0, $this->calculate($input, $this->pell(2, '702500'))['additional_minor']);
    }

    public function testExactCoaLimitedScheduledAndTermFractionsNeverUseDisplayedAmounts(): void
    {
        $pell = $this->pell(3, '1000001', '3');
        $pell['leu_milli'] = 599999;
        $result = $this->calculate($this->input(), $pell);
        self::assertSame(3, $result['additional_minor']);
        self::assertSame('1000001', $result['maximum_numerator']);
        self::assertSame('300000', $result['maximum_denominator']);
    }

    public function testUnreconciledPriorPaymentsInvalidPrecisionAndUnsupportedSequencesAreRejected(): void
    {
        foreach (
            ['scope' => 'changed_prior_basis', 'annual_limit_percent' => 101, 'annual_used_units' => -1,
            'year_round_qualified' => true, 'rounding' => 'invented', 'previous_periods' => 3,
            'previous_paid_minor' => 1, 'current_paid_minor' => 369751, 'reference' => '',
            'policy_reference' => '', 'qualified' => false] as $key => $value
        ) {
            $this->reject(fn() => $this->calculate(array_replace($this->input(), [$key => $value])));
        }
        $this->reject(fn() => $this->calculate(array_replace($this->input(), ['previous_periods' => 1])));
        $this->reject(fn() => $this->calculate(array_replace($this->input(), ['rounding' => 'whole_dollars',
            'current_paid_minor' => 1])));
        $pell = $this->pell();
        $pell['term_review']['term_role'] = 'fall';
        $this->reject(fn() => $this->calculate(array_replace($this->input(), ['previous_periods' => 1]), $pell));
    }
}
