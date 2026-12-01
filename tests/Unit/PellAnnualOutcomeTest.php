<?php

declare(strict_types=1);

namespace Tests\Unit;

use Domain\Aid\ValueObject\PellAnnualOutcome;
use Domain\Aid\ValueObject\PellScheduledAward;
use PHPUnit\Framework\TestCase;

final class PellAnnualOutcomeTest extends TestCase
{
    private function source(int $sai, string $eligible = ''): array
    {
        return ['sai' => $sai, 'pell' => ['eligible' => $eligible, 'maximum' => '', 'minimum' => '',
            'iasg' => '', 'cfh' => '', 'version' => '1']];
    }

    private function reject(callable $action): void
    {
        try {
            $action();
        } catch (\InvalidArgumentException) {
            self::addToAssertionCount(1);
            return;
        }
        self::fail('Unsupported annual inputs were treated as a qualified result.');
    }

    public function testActualBlankEligibilityAtTheOrdinaryCeilingProducesAnExplicitNoAward(): void
    {
        $result = PellAnnualOutcome::create(2026, PellScheduledAward::catalog(2026), $this->source(14790));
        self::assertSame(['status' => 'no_award', 'reason' => 'sai_ceiling'], $result['result']);
        self::assertSame('2026-12-01', $result['rules']['reviewed_on']);
        $this->reject(fn() => PellAnnualOutcome::create(2027, PellScheduledAward::catalog(2026), $this->source(14790)));
        $ceilingWithY = $this->source(14790, 'Y');
        $this->reject(fn() => PellAnnualOutcome::create(2026, PellScheduledAward::catalog(2026), $ceilingWithY));
    }

    public function testMinimumComparisonPrecedesRoundingAndActualMinimumOrSpecialIndicatorsRemainAwardRoutes(): void
    {
        $rules = PellScheduledAward::catalog(2026);
        $below = PellAnnualOutcome::create(2026, $rules, $this->source(6656));
        self::assertSame(['status' => 'no_award', 'reason' => 'below_minimum'], $below['result']);
        $this->reject(fn() => PellAnnualOutcome::create(2026, $rules, $this->source(6655)));
        $atMinimum = PellAnnualOutcome::create(2026, $rules, $this->source(6655, 'Y'));
        self::assertSame('award', $atMinimum['result']['status']);
        $minimum = $this->source(6656, 'Y');
        $minimum['pell']['minimum'] = '3';
        self::assertSame('award', PellAnnualOutcome::create(2026, $rules, $minimum)['result']['status']);
        $special = $this->source(14790, 'Y');
        $special['pell']['iasg'] = '1';
        self::assertSame('award', PellAnnualOutcome::create(2026, $rules, $special)['result']['status']);
    }

    public function testMissingUnknownAndUnexplainedBlankInputsAreNeverConvertedToZero(): void
    {
        $rules = PellScheduledAward::catalog(2026);
        $invalid = ['null_sai', 'unknown_version', 'missing_flag', 'unexplained_blank', 'special_blank', 'max_blank'];
        foreach ($invalid as $bad) {
            $source = $this->source(14790);
            match ($bad) {
                'null_sai' => $source['sai'] = null,
                'unknown_version' => $source['pell']['version'] = '',
                'missing_flag' => $source['pell'] = [],
                'unexplained_blank' => $source['sai'] = 1000,
                'special_blank' => $source['pell']['cfh'] = '1',
                'max_blank' => [$source['sai'] = 6656, $source['pell']['maximum'] = '1'],
            };
            $this->reject(fn() => PellAnnualOutcome::create(2026, $rules, $source));
        }
    }

    public function testQualifiedZeroIsExactAndForgedOutcomeOrRulesCannotReproduceIt(): void
    {
        $rules = PellScheduledAward::catalog(2026);
        $source = $this->source(14790);
        $review = PellAnnualOutcome::create(2026, $rules, $source);
        $cost = ['result' => ['annual_numerator' => '1000001', 'annual_denominator' => '3',
            'annual_display_minor' => 99999999]];
        $result = PellAnnualOutcome::scheduled($review, $rules, $source, $cost);
        self::assertSame('no_award', $result['route']);
        self::assertSame('0', $result['scheduled_numerator']);
        self::assertSame('1', $result['scheduled_denominator']);
        self::assertSame(0, $result['scheduled_display_minor']);
        $review['result']['reason'] = 'below_minimum';
        $this->reject(fn() => PellAnnualOutcome::scheduled($review, $rules, $source, $cost));
        $review = PellAnnualOutcome::create(2026, $rules, $source);
        $review['rules']['year'] = 2027;
        $this->reject(fn() => PellAnnualOutcome::scheduled($review, $rules, $source, $cost));
    }
}
