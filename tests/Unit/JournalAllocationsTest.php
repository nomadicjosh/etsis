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
        $remaining = [$a => 500, $b => -500];
        $valid = [['account_id' => $a, 'minor' => 200], ['account_id' => $b, 'minor' => -200]];
        self::assertSame([$a => 300, $b => -300], JournalAllocations::subtract($remaining, $valid));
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
                self::assertSame([$a => 500, $b => -500], $remaining);
            }
        }
    }

    public function testSameSignJournalLinesCombineButOpposingLinesDoNotSilentlyNet(): void
    {
        $a = EntityId::generate()->value;
        self::assertSame([$a => 500], JournalAllocations::totals([
            ['account_id' => $a, 'minor' => 200], ['account_id' => $a, 'minor' => 300],
        ]));
        self::assertSame([$a => -300], JournalAllocations::totals([
            ['account_id' => $a, 'minor' => 0], ['account_id' => $a, 'minor' => -300],
        ]));
        $this->expectException(\InvalidArgumentException::class);
        JournalAllocations::totals([
            ['account_id' => $a, 'minor' => 500], ['account_id' => $a, 'minor' => -200],
        ]);
    }
}
