<?php

declare(strict_types=1);

namespace Tests\Unit;

use Domain\Tuition\ValueObject\PaymentPlanSchema;
use PHPUnit\Framework\TestCase;

final class PaymentPlanSchemaTest extends TestCase
{
    private function template(string $currency = "USD"): array
    {
        return [
            "name" => "Fictional precise schedule",
            "currency" => $currency,
            "sources" => ["term_tuition"],
            "periods" => [
                ["due_day" => 30, "basis_points" => 3333],
                ["due_day" => 60, "basis_points" => 3333],
                ["due_day" => 90, "basis_points" => 3334],
            ],
        ];
    }
    public function testEveryCurrencyUsesIntegerMinorUnitsAndRemainderCannotLoseMoney(): void
    {
        foreach (["USD", "JPY", "KWD"] as $currency) {
            $rows = PaymentPlanSchema::distribute(
                $this->template($currency),
                "2026-08-01",
                10001,
            );
            self::assertSame([3333, 3333, 3335], array_column($rows, "minor"));
            self::assertSame(10001, array_sum(array_column($rows, "minor")));
        }
        $small = PaymentPlanSchema::distribute(
            $this->template(),
            "2026-08-01",
            1,
        );
        self::assertSame([["due_on" => "2026-10-30", "minor" => 1]], $small);
    }
    public function testPercentagesMustEqualExactlyOneHundredAndOffsetsMustBeUniqueAscending(): void
    {
        foreach (
            ["under", "over", "duplicate", "descending", "unknown-source"] as $case
        ) {
            $d = $this->template();
            if ($case === "under") {
                $d["periods"][0]["basis_points"]--;
            }
            if ($case === "over") {
                $d["periods"][0]["basis_points"]++;
            }
            if ($case === "duplicate") {
                $d["periods"][1]["due_day"] = 30;
            }
            if ($case === "descending") {
                $d["periods"][2]["due_day"] = 10;
            }
            if ($case === "unknown-source") {
                $d["sources"][] = "service_fee";
            }
            try {
                PaymentPlanSchema::template($d);
                self::fail("Invalid schedule was accepted: " . $case);
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }
    public function testIndividualDatesAndAmountsMustCoverTheExactBalanceOnce(): void
    {
        foreach (["amount", "date", "zero", "unknown-key"] as $case) {
            $rows = [
                ["due_on" => "2026-08-31", "minor" => 5000],
                ["due_on" => "2026-09-30", "minor" => 5000],
            ];
            if ($case === "amount") {
                $rows[1]["minor"]--;
            }
            if ($case === "date") {
                $rows[1]["due_on"] = "2026-09-31";
            }
            if ($case === "zero") {
                $rows[1]["minor"] = 0;
            }
            if ($case === "unknown-key") {
                $rows[1]["write_off"] = true;
            }
            try {
                PaymentPlanSchema::installments($rows, "USD", 10000);
                self::fail("Invalid individual arrangement accepted.");
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }
}
