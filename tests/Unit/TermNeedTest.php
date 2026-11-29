<?php

declare(strict_types=1);

namespace Tests\Unit;

use Domain\Aid\ValueObject\AttendanceCosts;
use Domain\Aid\ValueObject\TermNeed;
use PHPUnit\Framework\TestCase;

final class TermNeedTest extends TestCase
{
    public function testFullAnnualSaiAndExactUsdAmountsDetermineBoundedRemainingNeed(): void
    {
        $costs = array_fill_keys(AttendanceCosts::COMPONENTS, 0);
        $costs['tuition'] = 1500000;
        foreach ([-1500 => 0, 0 => 0, 2500 => 250000, 999999 => 99999900] as $sai => $used) {
            $r = TermNeed::calculate($costs, $sai, [['label' => 'Fictional Pell and scholarship', 'minor' => 850000]]);
            self::assertSame($sai * 100, $r['sai_minor']);
            self::assertSame($used, $r['effective_sai_minor']);
            self::assertSame(max(0, 1500000 - $used - 850000), $r['remaining_need_minor']);
            self::assertSame(650000, $r['remaining_coa_minor']);
        }
        $costs['tuition'] = 10001;
        $r = TermNeed::calculate($costs, 100, [['label' => 'Fictional other assistance', 'minor' => 1]]);
        self::assertSame(0, $r['remaining_need_minor']);
        self::assertSame(10000, $r['effective_sai_minor']);
    }

    public function testAssistanceAboveCostsIsReportedWithoutNegativeRoomOrAnAutomaticAwardDecision(): void
    {
        $costs = array_fill_keys(AttendanceCosts::COMPONENTS, 0);
        $costs['books'] = 100;
        $r = TermNeed::calculate($costs, -1, [['label' => 'Fictional assistance', 'minor' => 101]]);
        self::assertSame(0, $r['remaining_need_minor']);
        self::assertSame(0, $r['remaining_coa_minor']);
        self::assertSame(1, $r['assistance_above_cost_minor']);
    }

    public function testAssistanceListsAreBoundedAndUseIntegerNonnegativeAmounts(): void
    {
        foreach ([-1, 0.01, 100000000] as $minor) {
            try {
                TermNeed::assistance([['label' => 'Fictional assistance', 'minor' => $minor]]);
                self::fail('An unsupported amount was accepted.');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
        self::assertSame(0, TermNeed::assistance([]));
        $this->expectException(\InvalidArgumentException::class);
        TermNeed::assistance(array_fill(0, 41, ['label' => 'Fictional assistance', 'minor' => 0]));
    }
}
