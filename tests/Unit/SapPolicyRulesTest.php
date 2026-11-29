<?php

declare(strict_types=1);

namespace Tests\Unit;

use Domain\Aid\ValueObject\SapPolicyRules;
use Domain\Aid\ValueObject\SapRules;
use PHPUnit\Framework\TestCase;

final class SapPolicyRulesTest extends TestCase
{
    private function policy(): array
    {
        return ['minimum_gpa_milli' => 1500, 'pace_numerator' => 1, 'pace_denominator' => 2,
            'program_length_milli' => 120000, 'maximum_numerator' => 3, 'maximum_denominator' => 2,
            'progression' => ['basis' => 'attempted_milli', 'bands' => [
                ['from_milli' => 30000, 'minimum_gpa_milli' => 2000, 'pace_numerator' => 2, 'pace_denominator' => 3],
                ['from_milli' => 60000, 'minimum_gpa_milli' => 2500, 'pace_numerator' => 3, 'pace_denominator' => 4],
            ]]];
    }

    public function testExactCreditBoundariesApplyWithoutRoundingAndKeepTheGlobalTimeframe(): void
    {
        $p = $this->policy();
        foreach ([29999 => 1500, 30000 => 2000, 59999 => 2000, 60000 => 2500] as $credits => $minimum) {
            $m = ['attempted_milli' => $credits, 'completed_milli' => 20000,
                'gpa_milli' => 2000, 'remaining_milli' => 100000];
            $r = SapRules::calculate($p, $m);
            self::assertSame($minimum, $r['progression']['minimum_gpa_milli']);
            self::assertSame($credits < 60000, $r['gpa_met']);
            self::assertSame($credits * $r['progression']['pace_numerator'] <=
                20000 * $r['progression']['pace_denominator'], $r['pace_met']);
        }
        $m['remaining_milli'] = 120001;
        self::assertFalse(SapRules::calculate($p, $m)['timeframe_met']);
        $m['gpa_milli'] = null;
        self::assertNull(SapRules::calculate($p, $m)['gpa_met']);
    }

    public function testCompletedCreditBandsAreIndependentOfAttemptedHoursAndEarlierResultsKeepTheirShape(): void
    {
        $p = $this->policy();
        $m = ['attempted_milli' => 60000, 'completed_milli' => 30000,
            'gpa_milli' => 2000, 'remaining_milli' => 60000];
        $p['progression']['basis'] = 'completed_milli';
        $r = SapRules::calculate($p, $m);
        self::assertSame(30000, $r['progression']['from_milli']);
        self::assertSame(60000, $r['progression']['until_milli']);
        self::assertSame(30000, $r['progression']['credits_milli']);
        self::assertTrue($r['gpa_met']);
        self::assertFalse($r['pace_met']);
        unset($p['progression']);
        self::assertSame(['pace_met' => true, 'gpa_met' => true, 'timeframe_met' => true,
            'status' => 'standards_met'], SapRules::calculate($p, $m));
    }

    public function testInvalidProgressionPublicationsFailRatherThanReorderOrAssumeThresholds(): void
    {
        $p = $this->policy()['progression'];
        $bad = [$p, $p, $p, $p, $p, $p];
        $bad[0]['bands'][1]['from_milli'] = 30000;
        $bad[1]['bands'] = array_reverse($p['bands']);
        $bad[2]['bands'][0]['pace_numerator'] = 4;
        $bad[3]['bands'][0]['from_milli'] = 0;
        $bad[4]['bands'] = array_fill(0, 21, $p['bands'][0]);
        $bad[5]['basis'] = 'years';
        foreach ($bad as $value) {
            try {
                SapPolicyRules::progression($value);
                self::fail('An invalid institutional progression rule was accepted.');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }
}
