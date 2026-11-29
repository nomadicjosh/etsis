<?php

declare(strict_types=1);

namespace Tests\Unit;

use Domain\Aid\ValueObject\SapAcademicYears;
use Domain\Aid\ValueObject\SapRules;
use PHPUnit\Framework\TestCase;

final class SapAcademicYearsTest extends TestCase
{
    private function policy(): array
    {
        return ['minimum_gpa_milli' => 1500, 'pace_numerator' => 2, 'pace_denominator' => 3,
            'program_length_milli' => 120000, 'maximum_numerator' => 3, 'maximum_denominator' => 2,
            'frequency' => 'payment_period', 'academic_years' => ['program_length' => 'over_two',
                'second_year' => ['basis' => 'c_equivalent', 'minimum_gpa_milli' => 2000]]];
    }

    private function measures(): array
    {
        return ['gpa_milli' => 1999, 'attempted_milli' => 30000, 'completed_milli' => 20000,
            'remaining_milli' => 90000, 'academic_year_review' => ['stage' => 'second_year_end_or_later',
                'reference' => 'Fictional reviewed enrollment history.', 'calendar_reviewed' => true]];
    }

    public function testExactSecondYearThresholdChangesTheGpaResultWithoutUsingCreditsAsYears(): void
    {
        $p = $this->policy();
        foreach ([1999 => false, 2000 => true, 2001 => true] as $gpa => $met) {
            $m = array_replace($this->measures(), ['gpa_milli' => $gpa]);
            $r = SapRules::calculate($p, $m);
            self::assertSame($met, $r['gpa_met']);
            self::assertSame($met, $r['academic_years']['second_year_met']);
            self::assertSame($met ? 'standards_met' : 'standards_not_met', $r['status']);
        }
        $m = $this->measures();
        $m['academic_year_review']['stage'] = 'before_second_year_end';
        $m['attempted_milli'] = 120000;
        $m['completed_milli'] = 120000;
        $m['remaining_milli'] = 0;
        $r = SapRules::calculate($p, $m);
        self::assertTrue($r['gpa_met']);
        self::assertFalse($r['academic_years']['second_year_applies']);
        self::assertNull($r['academic_years']['second_year_met']);
    }

    public function testGraduationConsistentStandardsCannotWeakenAHigherProgressionThreshold(): void
    {
        $p = $this->policy();
        $p['academic_years']['second_year'] = ['basis' => 'graduation_consistent', 'minimum_gpa_milli' => 1700];
        $p['progression'] = ['basis' => 'attempted_milli', 'bands' => [[
            'from_milli' => 30000, 'minimum_gpa_milli' => 2500, 'pace_numerator' => 2, 'pace_denominator' => 3,
        ]]];
        $r = SapRules::calculate($p, $this->measures());
        self::assertTrue($r['academic_years']['second_year_met']);
        self::assertFalse($r['gpa_met']);
        self::assertSame(2500, $r['progression']['minimum_gpa_milli']);
        $m = array_replace($this->measures(), ['gpa_milli' => null]);
        self::assertSame('not_evaluable', SapRules::calculate($p, $m)['status']);
    }

    public function testShortProgramsNeedPaymentPeriodReviewsAndDoNotBorrowLongProgramCheckpoints(): void
    {
        $p = $this->policy();
        foreach (['one_or_less', 'over_one_through_two'] as $length) {
            $p['academic_years'] = ['program_length' => $length, 'second_year' => null];
            SapAcademicYears::policy($p);
            $m = $this->measures();
            $m['academic_year_review']['stage'] = 'not_applicable';
            self::assertFalse(SapRules::calculate($p, $m)['academic_years']['second_year_applies']);
        }
        $p['academic_years']['program_length'] = 'one_or_less';
        $p['frequency'] = 'annual';
        $this->expectException(\InvalidArgumentException::class);
        SapAcademicYears::policy($p);
    }

    public function testMissingOrFalseYearEvidenceAndUnsupportedStandardsAreNeverAssumed(): void
    {
        $p = $this->policy();
        foreach (['absent', 'not_applicable', 'false', 'unknown'] as $change) {
            $m = $this->measures();
            if ($change === 'absent') {
                unset($m['academic_year_review']);
            } elseif ($change === 'false') {
                $m['academic_year_review']['calendar_reviewed'] = false;
            } else {
                $m['academic_year_review']['stage'] = $change;
            }
            try {
                SapRules::calculate($p, $m);
                self::fail('An unqualified academic-year review was accepted.');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
        $p['academic_years']['second_year']['basis'] = 'credit_total';
        $this->expectException(\InvalidArgumentException::class);
        SapAcademicYears::policy($p);
    }

    public function testEarlierPoliciesAndResultsKeepTheirOriginalShape(): void
    {
        $p = $this->policy();
        $m = $this->measures();
        unset($p['academic_years'], $m['academic_year_review']);
        self::assertSame(['pace_met' => true, 'gpa_met' => true, 'timeframe_met' => true,
            'status' => 'standards_met'], SapRules::calculate($p, $m));
        $m['academic_year_review'] = $this->measures()['academic_year_review'];
        $this->expectException(\InvalidArgumentException::class);
        SapRules::calculate($p, $m);
    }

    public function testMissingStandardsNullRulesAndNonintegerThresholdsAreRefused(): void
    {
        foreach (['null', 'missing', 'zero', 'fraction', 'too_high', 'short_with_checkpoint'] as $change) {
            $p = $this->policy();
            if ($change === 'null') {
                $p['academic_years'] = null;
            } elseif ($change === 'missing') {
                $p['academic_years']['second_year'] = null;
            } elseif ($change === 'short_with_checkpoint') {
                $p['academic_years']['program_length'] = 'over_one_through_two';
            } else {
                $p['academic_years']['second_year']['minimum_gpa_milli'] = match ($change) {
                    'zero' => 0, 'fraction' => 2.0, 'too_high' => 10001,
                };
            }
            try {
                SapAcademicYears::policy($p);
                self::fail('An unsupported qualitative standard was accepted.');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }
}
