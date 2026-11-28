<?php

declare(strict_types=1);

namespace Tests\Unit;

use Infrastructure\Payments\StripeProcessorStatementGateway;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StripeProcessorStatementGatewayTest extends TestCase
{
    private function fixture(): array
    {
        return [
            "connection" => [
                "secret" => "sk_test_fictional",
                "merchant" => "acct_fictional",
                "currency" => "USD",
                "live" => false,
            ],
            "account" => [
                "id" => "acct_fictional",
                "object" => "account",
                "email" => "fictional-private@example.invalid",
            ],
            "payout" => [
                "id" => "po_fictional",
                "object" => "payout",
                "automatic" => true,
                "livemode" => false,
                "status" => "paid",
                "type" => "bank_account",
                "reconciliation_status" => "completed",
                "balance_transaction" => "txn_payout",
                "currency" => "usd",
                "amount" => 975,
                "destination" => "ba_private_fictional",
            ],
            "page" => [
                "object" => "list",
                "has_more" => false,
                "data" => [
                    [
                        "id" => "txn_fictional",
                        "object" => "balance_transaction",
                        "status" => "available",
                        "currency" => "usd",
                        "type" => "charge",
                        "amount" => 1000,
                        "fee" => 25,
                        "net" => 975,
                        "created" => 1786320000,
                        "available_on" => 1786492800,
                        "source" => "ch_fictional",
                        "description" => "PRIVATE FICTIONAL DESCRIPTION",
                    ],
                ],
            ],
        ];
    }

    private function gateway(
        array $f,
        array &$calls,
    ): StripeProcessorStatementGateway {
        $http = $this->createStub(\Stripe\HttpClient\ClientInterface::class);
        $http
            ->method("request")
            ->willReturnCallback(static function (
                $method,
                $url,
                $headers,
                $params,
            ) use (
                $f,
                &$calls
): array {
                $path = parse_url($url, PHP_URL_PATH);
                $calls[] = [$method, $path, $params];
                $v = match ($path) {
                    "/v1/account" => $f["account"],
                    "/v1/payouts/po_fictional" => $f["payout"],
                    "/v1/balance_transactions" => $f["page"],
                    default => throw new \LogicException(),
                };
                return [json_encode($v, JSON_THROW_ON_ERROR), 200, []];
            });
        return new StripeProcessorStatementGateway($http);
    }

    public function testBoundedGetOnlyPaginationMinimizesPrivateProviderFields(): void
    {
        $f = $this->fixture();
        $calls = [];
        $r = $this->gateway($f, $calls)->page(
            $f["connection"],
            "po_fictional",
            "txn_previous",
        );
        self::assertSame(975, $r["payout"]["amount_minor"]);
        self::assertSame(975, $r["rows"][0]["net_minor"]);
        self::assertSame(["get", "get", "get"], array_column($calls, 0));
        self::assertSame(
            [
                "payout" => "po_fictional",
                "limit" => 50,
                "starting_after" => "txn_previous",
            ],
            $calls[2][2],
        );
        $serialized = json_encode($r, JSON_THROW_ON_ERROR);
        foreach (
            [
                "secret",
                "email",
                "destination",
                "description",
                "sk_test",
                "PRIVATE",
            ] as $private
        ) {
            self::assertStringNotContainsString($private, $serialized);
        }
    }

    public static function rejected(): array
    {
        return [
            "manual" => ["payout", "automatic", false],
            "pending inventory" => [
                "payout",
                "reconciliation_status",
                "in_progress",
            ],
            "failed" => ["payout", "status", "failed"],
            "different merchant" => ["account", "id", "acct_other"],
            "different mode" => ["payout", "livemode", true],
            "reversal" => ["payout", "reversed_by", "po_other"],
            "currency" => ["payout", "currency", "eur"],
            "amount" => ["payout", "amount", "975"],
        ];
    }

    #[DataProvider("rejected")]
    public function testRejectsUnverifiablePayoutsBeforeListingAndScrubsResponses(
        string $part,
        string $key,
        mixed $value,
    ): void {
        $f = $this->fixture();
        $f[$part][$key] = $value;
        $calls = [];
        try {
            $this->gateway($f, $calls)->page($f["connection"], "po_fictional");
            self::fail("Unverifiable payout was accepted.");
        } catch (\DomainException $e) {
            self::assertSame(
                "The automatic payout inventory could not be verified.",
                $e->getMessage(),
            );
        }
        self::assertLessThan(3, count($calls));
    }

    public function testPreservesUnsupportedTransactionsAsExplicitInventoryFactsAndRejectsForeignCurrency(): void
    {
        $f = $this->fixture();
        $f["page"]["data"][0]["type"] = "refund";
        $calls = [];
        self::assertSame(
            "refund",
            $this->gateway($f, $calls)->page($f["connection"], "po_fictional")[
                "rows"
            ][0]["type"],
        );
        $f["page"]["data"][0]["currency"] = "eur";
        $this->expectException(\DomainException::class);
        $this->gateway($f, $calls)->page($f["connection"], "po_fictional");
    }
}
