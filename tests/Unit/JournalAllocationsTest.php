<?php

declare(strict_types=1);

namespace Tests\Unit;

use Domain\Payments\ValueObject\JournalAllocations;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;

final class JournalAllocationsTest extends TestCase
{
    public function testSignedCreditsAndCostsCannotBorrowOppositeOrUnrelatedAccountCapacity(): void
    {
        $a = EntityId::generate()->value;
        $b = EntityId::generate()->value;
        $original = [['account_id' => $a, 'minor' => 500], ['account_id' => $b, 'minor' => -500]];
        $remaining = JournalAllocations::totals($original);
        $valid = [['account_id' => $a, 'minor' => 200], ['account_id' => $b, 'minor' => -200]];
        self::assertSame(
            [['account_id' => $a, 'minor' => 300], ['account_id' => $b, 'minor' => -300]],
            JournalAllocations::summary(JournalAllocations::subtract($remaining, $valid))
        );
        foreach (
            [
            [['account_id' => $a, 'minor' => -200], ['account_id' => $b, 'minor' => 200]],
            [['account_id' => $a, 'minor' => 501], ['account_id' => $b, 'minor' => -501]],
            [['account_id' => EntityId::generate()->value, 'minor' => 200], ['account_id' => $b, 'minor' => -200]],
            [['account_id' => $a, 'minor' => 200], ['account_id' => $a, 'minor' => -200]],
            [['account_id' => $a, 'minor' => 200], ['account_id' => $b, 'minor' => -199]],
            ] as $invalid
        ) {
            try {
                JournalAllocations::subtract($remaining, $invalid);
                self::fail('An invalid signed allocation consumed journal capacity.');
            } catch (\InvalidArgumentException) {
                self::assertSame($original, JournalAllocations::summary($remaining));
            }
        }
    }

    public function testSameSignJournalLinesCombineButOpposingLinesDoNotSilentlyNet(): void
    {
        $a = EntityId::generate()->value;
        self::assertSame(
            [['account_id' => $a, 'minor' => 500]],
            JournalAllocations::summary(JournalAllocations::totals([
            ['account_id' => $a, 'minor' => 200], ['account_id' => $a, 'minor' => 300],
            ]))
        );
        self::assertSame(
            [['account_id' => $a, 'minor' => -300]],
            JournalAllocations::summary(JournalAllocations::totals([
            ['account_id' => $a, 'minor' => 0], ['account_id' => $a, 'minor' => -300],
            ]))
        );
        self::assertSame(
            [['account_id' => $a, 'minor' => -200], ['account_id' => $a, 'minor' => 500]],
            JournalAllocations::summary(JournalAllocations::totals([
            ['account_id' => $a, 'minor' => 500], ['account_id' => $a, 'minor' => -200],
            ]))
        );
    }

    public function testEqualOpposingAmountsRemainUnallocatedUntilBothSidesAreClaimed(): void
    {
        $a = EntityId::generate()->value;
        $b = EntityId::generate()->value;
        $full = JournalAllocations::totals([
            ['account_id' => $a, 'minor' => 500], ['account_id' => $a, 'minor' => -500],
            ['account_id' => $b, 'minor' => -500], ['account_id' => $b, 'minor' => 500],
        ]);
        self::assertCount(4, array_filter($full));
        $cost = [['account_id' => $a, 'minor' => 500], ['account_id' => $b, 'minor' => -500]];
        $credit = [['account_id' => $a, 'minor' => -500], ['account_id' => $b, 'minor' => 500]];
        $remaining = JournalAllocations::subtract($full, $cost);
        self::assertCount(2, array_filter($remaining));
        $remaining = JournalAllocations::subtract($remaining, $credit);
        self::assertSame([], array_filter($remaining));
        $released = JournalAllocations::release($remaining, $credit, $full);
        self::assertCount(2, array_filter($released));
        self::assertSame($remaining, JournalAllocations::subtract($released, $credit));
        $this->expectException(\InvalidArgumentException::class);
        JournalAllocations::subtract($released, $cost);
    }

    public function testReleaseCannotExceedItsOriginalRecordedSideCapacity(): void
    {
        $a = EntityId::generate()->value;
        $b = EntityId::generate()->value;
        $lines = [['account_id' => $a, 'minor' => 500], ['account_id' => $b, 'minor' => -500]];
        $full = JournalAllocations::totals($lines);
        $this->expectException(\InvalidArgumentException::class);
        JournalAllocations::release($full, $lines, $full);
    }

    public function testAnOpposingAmountCannotHideAnOversizedDebitTotal(): void
    {
        $a = EntityId::generate()->value;
        $this->expectException(\InvalidArgumentException::class);
        JournalAllocations::totals([
            ['account_id' => $a, 'minor' => 2000000000], ['account_id' => $a, 'minor' => -2000000000],
            ['account_id' => $a, 'minor' => 1],
        ]);
    }
}
