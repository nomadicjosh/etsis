<?php

declare(strict_types=1);

namespace Tests\Unit;

use Infrastructure\Payments\StripeSettlementGateway;
use PHPUnit\Framework\TestCase;

final class StripeSettlementGatewayTest extends TestCase
{
    private function fixtures(string $type = "charge"): array
    {
        $intent = [
            "id" => "pi_fictional",
            "object" => "payment_intent",
            "livemode" => false,
            "amount_received" => 1000,
            "currency" => "usd",
            "status" => "succeeded",
            "capture_method" => "manual",
            "metadata" => ["sis_payment_id" => "00000000000000000000000001"],
        ];
        $charge = [
            "id" => "ch_fictional",
            "object" => "charge",
            "livemode" => false,
            "captured" => true,
            "paid" => true,
            "amount_captured" => 1000,
            "currency" => "usd",
            "payment_intent" => "pi_fictional",
            "balance_transaction" => "txn_fictional",
            "payment_method_details" => [
                "type" => "card",
                "card" => ["last4" => "4242"],
            ],
            "billing_details" => ["email" => "fictional@example.invalid"],
        ];
        $payout = [
            "id" => "po_fictional",
            "object" => "payout",
            "livemode" => false,
            "status" => "paid",
            "type" => "bank_account",
            "balance_transaction" => "txn_fictional",
            "amount" => 975,
            "currency" => "usd",
            "destination" => "ba_fictional_private",
        ];
        $tx = [
            "id" => "txn_fictional",
            "object" => "balance_transaction",
            "amount" => 1000,
            "fee" => 25,
            "net" => 975,
            "currency" => "usd",
            "status" => "available",
            "created" => 1786320000,
            "available_on" => 1786492800,
            "type" => $type,
            "source" => $charge,
        ];
        if ($type === "payout") {
            $tx = array_replace($tx, [
                "amount" => -975,
                "fee" => 0,
                "net" => -975,
                "source" => $payout,
            ]);
        } elseif ($type === "stripe_fee") {
            $tx = array_replace($tx, [
                "amount" => 50,
                "fee" => 0,
                "net" => 50,
                "source" => null,
            ]);
        }
        return [
            "account" => ["id" => "acct_fictional", "object" => "account"],
            "tx" => $tx,
            "intent" => $intent,
            "payout" => $payout,
            "connection" => [
                "merchant" => "acct_fictional",
                "live" => false,
                "currency" => "USD",
                "secret" => "sk_test_fictional",
            ],
        ];
    }
    private function client(array &$f, array &$calls): StripeSettlementGateway
    {
        $http = $this->createStub(\Stripe\HttpClient\ClientInterface::class);
        $http
            ->method("request")
            ->willReturnCallback(static function (
                $method,
                $url,
                $headers,
                $params,
            ) use (
                &$f,
                &$calls
): array {
                $path = parse_url($url, PHP_URL_PATH);
                $calls[] = [
                    "method" => $method,
                    "path" => $path,
                    "params" => $params,
                ];
                $result = match ($path) {
                    "/v1/account" => $f["account"],
                    "/v1/balance_transactions/txn_fictional" => $f["tx"],
                    "/v1/payment_intents/pi_fictional" => $f["intent"],
                    "/v1/payouts/po_fictional" => $f["payout"],
                    default => throw new \LogicException(
                        "Unexpected provider mutation or route.",
                    ),
                };
                return [json_encode($result, JSON_THROW_ON_ERROR), 200, []];
            });
        return new StripeSettlementGateway($http);
    }
    public function testAuthenticatedChargeAndIntentAreMinimizedWithoutAnyProviderMutation(): void
    {
        $f = $this->fixtures();
        $calls = [];
        $result = $this->client($f, $calls)->settlement(
            $f["connection"],
            "transaction",
            "txn_fictional",
        );
        self::assertSame("payment_fee", $result["kind"]);
        self::assertSame(25, $result["fee_minor"]);
        self::assertSame(["get", "get", "get"], array_column($calls, "method"));
        self::assertSame(["expand" => ["source"]], $calls[1]["params"]);
        self::assertStringNotContainsString(
            "fictional@example.invalid",
            json_encode($result),
        );
        self::assertStringNotContainsString("4242", json_encode($result));
        self::assertStringNotContainsString("sk_test_", json_encode($result));
    }
    public function testPayoutAndItsBalanceReferenceIdentifyOneCanonicalItem(): void
    {
        $f = $this->fixtures("payout");
        $calls = [];
        $client = $this->client($f, $calls);
        $payout = $client->settlement(
            $f["connection"],
            "payout",
            "po_fictional",
        );
        $transaction = $client->settlement(
            $f["connection"],
            "transaction",
            "txn_fictional",
        );
        self::assertSame($payout, $transaction);
        self::assertSame(975, $payout["payout_minor"]);
        self::assertStringNotContainsString(
            "ba_fictional_private",
            json_encode($payout),
        );
        self::assertSame(
            ["get"],
            array_values(array_unique(array_column($calls, "method"))),
        );
    }
    public function testStandaloneFeeCreditsRetainTheirSignedNetMovement(): void
    {
        $f = $this->fixtures("stripe_fee");
        $calls = [];
        $result = $this->client($f, $calls)->settlement(
            $f["connection"],
            "transaction",
            "txn_fictional",
        );
        self::assertSame("provider_fee", $result["kind"]);
        self::assertSame(50, $result["net_minor"]);
    }
    public function testAPayoutThatHasFailedCannotBeRecordedAsBankReceipt(): void
    {
        $f = $this->fixtures("payout");
        $calls = [];
        $f["payout"]["status"] = "failed";
        $f["tx"]["source"] = $f["payout"];
        $this->expectException(\DomainException::class);
        $this->client($f, $calls)->settlement(
            $f["connection"],
            "payout",
            "po_fictional",
        );
    }
    public function testUnknownMerchantsAndInconsistentAmountsFailClosed(): void
    {
        $f = $this->fixtures();
        $calls = [];
        $f["account"]["id"] = "acct_other";
        try {
            $this->client($f, $calls)->settlement(
                $f["connection"],
                "transaction",
                "txn_fictional",
            );
            self::fail("Wrong merchant accepted.");
        } catch (\DomainException) {
            self::assertCount(1, $calls);
        }
        $f = $this->fixtures();
        $f["tx"]["net"] = 999;
        $this->expectException(\DomainException::class);
        $this->client($f, $calls)->settlement(
            $f["connection"],
            "transaction",
            "txn_fictional",
        );
    }
}
