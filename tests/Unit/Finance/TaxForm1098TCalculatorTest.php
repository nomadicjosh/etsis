<?php

declare(strict_types=1);

namespace Tests\Unit\Finance;

use DateTimeZone;
use Domain\Finance\Service\TaxForm1098TCalculator;
use PHPUnit\Framework\TestCase;

final class TaxForm1098TCalculatorTest extends TestCase
{
    private int $next = 0;

    private function calculator(): TaxForm1098TCalculator
    {
        return new TaxForm1098TCalculator(new DateTimeZone('America/Los_Angeles'));
    }

    /** One fictional posting; times are UTC as the reporting projection stores them. */
    private function row(string $type, int $minor, string $at, array $extra = []): array
    {
        $this->next++;
        return $extra + [
            'operation_id' => sprintf('01J%023d', $this->next), 'account_id' => 'ACCOUNTFALL',
            'type' => $type, 'amount_minor' => $minor, 'currency' => 'USD', 'recorded_at' => $at,
            'reversed' => 0, 'reversed_at' => null, 'payment_method' => null,
            'charge_source' => $type === 'charge' ? 'term_tuition' : null, 'corrects_operation_id' => null,
            'source_operation_id' => null, 'term_code' => '2025FA', 'term_starts_on' => '2025-08-25',
        ];
    }

    public function testBoxOneCountsPaymentsFromAnySourceOnlyUpToQualifiedChargesAndBoxFiveTheScholarships(): void
    {
        $rows = [
            $this->row('charge', 300000, '2025-08-01 17:00:00'),
            $this->row('charge', 10000, '2025-08-01 17:00:00', ['charge_source' => 'manual_charge']),
            $lab = $this->row('charge', 20000, '2025-08-01 17:00:00', ['charge_source' => 'manual_charge']),
            $this->row('charge', 1500, '2025-08-02 17:00:00', ['charge_source' => null]),
            $this->row('payment', 200000, '2025-09-01 17:00:00', ['payment_method' => 'card']),
            $this->row('payment', 50000, '2025-09-02 17:00:00', ['payment_method' => 'loan']),
            $this->row('payment', 60000, '2025-08-03 17:00:00', ['payment_method' => 'scholarship']),
            $this->row('payment', 40000, '2025-08-04 17:00:00', ['payment_method' => 'grant']),
        ];
        $result = $this->calculator()->calculate(2025, $rows, ['ACCOUNTFALL:' . $lab['operation_id'] => true]);
        self::assertSame(320000, $result['summary']['qualified_billed_through']);
        self::assertSame(320000, $result['box1'], 'Payments of 350000 are capped at qualified charges of 320000.');
        self::assertSame(100000, $result['box5']);
        self::assertSame(0, $result['box4']);
        self::assertTrue($result['reportable']);

        $unclassified = $this->calculator()->calculate(2025, $rows, []);
        self::assertSame(300000, $unclassified['box1'], 'An unclassified manual charge is not qualified.');
    }

    public function testRefundsReduceTheYearAndARefundOfAnEarlierYearsPaymentIsReportedInBoxFour(): void
    {
        $rows = [
            $this->row('charge', 100000, '2024-08-01 17:00:00'),
            $this->row('payment', 100000, '2024-08-02 17:00:00', ['payment_method' => 'card']),
            $this->row('refund', 30000, '2025-02-01 17:00:00'),
        ];
        $prior = $this->calculator()->calculate(2024, $rows, []);
        self::assertSame(100000, $prior['box1']);
        $result = $this->calculator()->calculate(2025, $rows, []);
        self::assertSame(0, $result['box1']);
        self::assertSame(30000, $result['box4']);
        self::assertTrue($result['reportable']);

        $rows[] = $this->row('charge', 50000, '2025-08-01 17:00:00');
        $rows[] = $this->row('payment', 50000, '2025-08-02 17:00:00', ['payment_method' => 'cash']);
        $rows[] = $this->row('refund', 10000, '2025-09-01 17:00:00');
        $mixed = $this->calculator()->calculate(2025, $rows, []);
        self::assertSame(10000, $mixed['box1'], 'Refunds and new payments in one year are netted.');
        self::assertSame(0, $mixed['box4']);
    }

    public function testACreditOnAnEarlierYearsQualifiedChargeIsAPriorYearAdjustment(): void
    {
        $rows = [
            $tuition = $this->row('charge', 100000, '2024-08-01 17:00:00'),
            $this->row('payment', 100000, '2024-08-02 17:00:00', ['payment_method' => 'card']),
        ];
        $rows[] = $this->row('charge_credit', 40000, '2025-01-15 17:00:00', [
            'source_operation_id' => $tuition['operation_id'], 'charge_source' => null,
        ]);
        $result = $this->calculator()->calculate(2025, $rows, []);
        self::assertSame(0, $result['box1']);
        self::assertSame(40000, $result['box4']);

        $parking = $this->row('charge', 5000, '2024-08-01 17:00:00', ['charge_source' => 'manual_charge']);
        $credit = $this->row('charge_credit', 5000, '2025-01-15 17:00:00', [
            'source_operation_id' => $parking['operation_id'], 'charge_source' => null,
        ]);
        $other = $this->calculator()->calculate(2025, [$parking, $credit], []);
        self::assertSame(0, $other['box4'], 'A credit on a charge that was never qualified changes nothing.');
    }

    public function testReversalsAndCorrectionsFollowTheirOriginalAndBoxSixReportsAnEarlierScholarshipReduction(): void
    {
        $manual = $this->row('charge', 20000, '2025-08-01 17:00:00', [
            'charge_source' => 'manual_charge', 'reversed' => 1, 'reversed_at' => '2025-08-05 17:00:00',
        ]);
        $replacement = $this->row('charge', 25000, '2025-08-05 17:00:00', [
            'charge_source' => 'manual_charge', 'corrects_operation_id' => $manual['operation_id'],
        ]);
        $paid = $this->row('payment', 30000, '2025-08-06 17:00:00', ['payment_method' => 'card']);
        $key = 'ACCOUNTFALL:' . $manual['operation_id'];
        $result = $this->calculator()->calculate(2025, [$manual, $replacement, $paid], [$key => true]);
        self::assertSame(25000, $result['box1'], 'The correction keeps the original classification.');

        $scholarship = $this->row('payment', 50000, '2024-08-01 17:00:00', [
            'payment_method' => 'scholarship', 'reversed' => 1, 'reversed_at' => '2025-03-01 17:00:00',
        ]);
        $later = $this->calculator()->calculate(2025, [$scholarship], []);
        self::assertSame(0, $later['box5']);
        self::assertSame(50000, $later['box6']);
        self::assertTrue($later['reportable']);
        $same = $this->row('payment', 50000, '2025-08-01 17:00:00', [
            'payment_method' => 'grant', 'reversed' => 1, 'reversed_at' => '2025-09-01 17:00:00',
        ]);
        self::assertFalse($this->calculator()->calculate(2025, [$same], [])['reportable']);
    }

    public function testTheInstitutionsCalendarYearBoxSevenAndOtherCurrencies(): void
    {
        $spring = $this->row('charge', 80000, '2025-11-10 17:00:00', ['term_starts_on' => '2026-01-12']);
        $paid = $this->row('payment', 80000, '2026-01-01 05:00:00', ['payment_method' => 'card']);
        $result = $this->calculator()->calculate(2025, [$spring, $paid], []);
        self::assertSame(80000, $result['box1'], 'New Year\'s Eve evening in Los Angeles is still 2025.');
        self::assertTrue($result['box7']);
        self::assertSame(0, $this->calculator()->calculate(2026, [$spring, $paid], [])['box1']);
        $lateCharge = $this->row('charge', 50000, '2026-11-10 17:00:00', ['term_starts_on' => '2026-08-24']);
        $lateNight = $this->row('payment', 50000, '2027-01-01 05:54:00', ['payment_method' => 'card']);
        self::assertSame(
            50000,
            $this->calculator()->calculate(2026, [$lateCharge, $lateNight], [])['box1'],
            'A payment at 05:54 UTC on 2027-01-01 is New Year\'s Eve in Los Angeles, so it counts in 2026.',
        );
        self::assertSame(0, $this->calculator()->calculate(2027, [$lateCharge, $lateNight], [])['box1']);

        $april = $this->row('charge', 80000, '2025-11-10 17:00:00', ['term_starts_on' => '2026-04-01']);
        self::assertFalse($this->calculator()->calculate(2025, [$april, $paid], [])['box7']);

        $euro = $this->row('payment', 1000, '2025-03-01 17:00:00', ['currency' => 'EUR']);
        $flagged = $this->calculator()->calculate(2025, [$euro], []);
        self::assertTrue($flagged['other_currency']);
        self::assertFalse($flagged['reportable']);
        self::assertSame([], array_filter($flagged['lines'], static fn(array $l): bool => $l['amount_minor'] === 1000));
    }
}
