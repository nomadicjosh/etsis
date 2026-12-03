<?php

declare(strict_types=1);

namespace Tests\Unit;

use Domain\Finance\ValueObject\Money;
use Domain\Tuition\ValueObject\RefundSchema;
use PHPUnit\Framework\TestCase;

final class InvoiceRefundShareTest extends TestCase
{
    public function testZeroAcademicCreditsAndAbsentEnrollmentCannotReceiveTermFeeShares(): void
    {
        $fee = ['source' => 'term_fee', 'minor' => 1001, 'enrollment_id' => null];
        self::assertSame(0, RefundSchema::eligibleMinor($fee, ['audit' => ['credits_milli' => 0]], 'audit', false));
        $academic = ['course' => ['credits_milli' => 3000]];
        self::assertSame(0, RefundSchema::eligibleMinor($fee, $academic, 'absent', false));
        self::assertSame(0, RefundSchema::eligibleMinor($fee, [], 'absent', true));
    }

    public function testUnequalOriginalCreditsUseExactHalfUpMinorUnitsAtSupportedAmountLimit(): void
    {
        $courses = ['a' => ['credits_milli' => 999999], 'b' => ['credits_milli' => 333333]];
        foreach (['term_fee', 'term_tuition'] as $source) {
            $line = ['source' => $source, 'minor' => Money::MAX_MINOR, 'enrollment_id' => null];
            self::assertSame(1500000000, RefundSchema::eligibleMinor($line, $courses, 'a', false));
            self::assertSame(500000000, RefundSchema::eligibleMinor($line, $courses, 'b', true));
        }
        $fee = ['source' => 'term_fee', 'minor' => 1001, 'enrollment_id' => null];
        self::assertSame(751, RefundSchema::eligibleMinor($fee, $courses, 'a', false));
        self::assertSame(250, RefundSchema::eligibleMinor($fee, $courses, 'b', false));
    }

    public function testOnlyCourseLinkedFeesRemainExcludedAfterEarlyReversal(): void
    {
        $courses = ['a' => ['credits_milli' => 3000]];
        foreach (['section_fee', 'credit_fee'] as $source) {
            $line = ['source' => $source, 'minor' => 1000, 'enrollment_id' => 'a'];
            self::assertSame(0, RefundSchema::eligibleMinor($line, $courses, 'a', true));
            self::assertSame(1000, RefundSchema::eligibleMinor($line, $courses, 'a', false));
            self::assertSame(0, RefundSchema::eligibleMinor($line, $courses, 'b', false));
        }
    }
}
