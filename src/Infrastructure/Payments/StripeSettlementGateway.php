<?php

declare(strict_types=1);

namespace Infrastructure\Payments;

use Domain\Payments\Service\SettlementGateway;
use Domain\Payments\ValueObject\SettlementSchema;
use DomainException;
use Stripe\HttpClient\ClientInterface;
use Stripe\HttpClient\CurlClient;
use Stripe\Stripe;
use Stripe\StripeClient;

/** Point lookups only. Never initiate a payout, refund, charge or bank operation. */
final readonly class StripeSettlementGateway implements SettlementGateway
{
    public function __construct(private ?ClientInterface $transport = null)
    {
    }

    public function settlement(
        #[\SensitiveParameter] array $connection,
        string $kind,
        string $reference,
    ): array {
        if (!in_array($kind, ["transaction", "payout"], true)) {
            throw new DomainException(
                "Choose a balance transaction or payout.",
            );
        }
        SettlementSchema::providerId(
            $reference,
            $kind === "payout" ? "po" : "txn",
        );
        $http = new CurlClient();
        $http->setTimeout(10);
        $http->setConnectTimeout(3);
        \Stripe\ApiRequestor::setHttpClient($this->transport ?? $http);
        Stripe::setEnableTelemetry(false);
        Stripe::setMaxNetworkRetries(0);
        $client = new StripeClient($connection["secret"]);
        $deadline = microtime(true) + 20;
        $read = static function (callable $request) use ($deadline): array {
            if (microtime(true) >= $deadline) {
                throw new DomainException();
            }
            $result = $request()->toArray();
            if (strlen(json_encode($result, JSON_THROW_ON_ERROR)) > 131072) {
                throw new DomainException();
            }
            return $result;
        };
        try {
            $account = $read(static fn() => $client->accounts->retrieve());
            if (($account["id"] ?? null) !== $connection["merchant"]) {
                throw new DomainException();
            }
            $payout =
            $kind === "payout"
            ? $read(
                static fn() => $client->payouts->retrieve($reference),
            )
            : null;
            $transaction =
            $kind === "payout"
            ? $payout["balance_transaction"] ?? null
            : $reference;
            SettlementSchema::providerId($transaction, "txn");
            $tx = $read(
                static fn() => $client->balanceTransactions->retrieve(
                    $transaction,
                    ["expand" => ["source"]],
                ),
            );
            if (
                ($tx["id"] ?? null) !== $transaction ||
                ($tx["object"] ?? null) !== "balance_transaction" ||
                ($tx["exchange_rate"] ?? null) !== null ||
                !in_array($tx["status"] ?? null, ["pending", "available"], true)
            ) {
                throw new DomainException();
            }
            $date = static function (mixed $value): string {
                if (!is_int($value) || $value < 1 || $value > 4102444800) {
                    throw new DomainException();
                }
                return gmdate("Y-m-d", $value);
            };
            $s = [
                "provider" => "stripe",
                "merchant" => $connection["merchant"],
                "live" => $connection["live"],
                "transaction_id" => $transaction,
                "source_id" => null,
                "kind" => null,
                "currency" => strtoupper($tx["currency"] ?? ""),
                "gross_minor" => $tx["amount"] ?? null,
                "fee_minor" => $tx["fee"] ?? null,
                "net_minor" => $tx["net"] ?? null,
                "created_on" => $date($tx["created"] ?? null),
                "available_on" => $date($tx["available_on"] ?? null),
                "payment_id" => null,
                "intent" => null,
                "payout_id" => null,
                "payout_minor" => 0,
            ];
            if ($s["currency"] !== $connection["currency"]) {
                throw new DomainException();
            }
            if (($tx["type"] ?? null) === "charge") {
                $charge = $tx["source"] ?? null;
                $intent = $charge["payment_intent"] ?? null;
                if (is_string($intent)) {
                    SettlementSchema::providerId($intent, "pi");
                    $intent = $read(
                        static fn() => $client->paymentIntents->retrieve(
                            $intent,
                        ),
                    );
                }
                if (
                    !is_array($charge) ||
                    !is_array($intent) ||
                    ($charge["object"] ?? null) !== "charge" ||
                    ($charge["payment_method_details"]["type"] ?? null) !==
                        "card" ||
                    ($charge["livemode"] ?? null) !== $connection["live"] ||
                    ($intent["livemode"] ?? null) !== $connection["live"] ||
                    ($charge["captured"] ?? null) !== true ||
                    ($charge["paid"] ?? null) !== true ||
                    ($charge["balance_transaction"] ?? null) !== $transaction ||
                    ($charge["amount_captured"] ?? null) !==
                        $s["gross_minor"] ||
                    ($intent["amount_received"] ?? null) !==
                        $s["gross_minor"] ||
                    ($intent["status"] ?? null) !== "succeeded" ||
                    ($intent["capture_method"] ?? null) !== "manual" ||
                    strtoupper($charge["currency"] ?? "") !== $s["currency"] ||
                    strtoupper($intent["currency"] ?? "") !== $s["currency"]
                ) {
                    throw new DomainException();
                }
                $s["kind"] = "payment_fee";
                $s["source_id"] = $charge["id"];
                $s["intent"] = $intent["id"];
                $s["payment_id"] =
                $intent["metadata"]["sis_payment_id"] ?? null;
            } elseif (
                in_array(
                    $tx["type"] ?? null,
                    ["stripe_fee", "stripe_fx_fee", "tax_fee"],
                    true,
                )
            ) {
                if (($tx["source"] ?? null) !== null || $payout !== null) {
                    throw new DomainException();
                }
                $s["kind"] = "provider_fee";
            } elseif (($tx["type"] ?? null) === "payout") {
                $source = is_array($tx["source"] ?? null)
                ? $tx["source"]["id"]
                : $tx["source"] ?? null;
                SettlementSchema::providerId($source, "po");
                $payout ??= $read(
                    static fn() => $client->payouts->retrieve($source),
                );
                if (
                    ($payout["id"] ?? null) !== $source ||
                    ($payout["balance_transaction"] ?? null) !== $transaction ||
                    ($payout["object"] ?? null) !== "payout" ||
                    ($payout["livemode"] ?? null) !== $connection["live"] ||
                    ($payout["status"] ?? null) !== "paid" ||
                    ($payout["type"] ?? null) !== "bank_account" ||
                    ($payout["failure_balance_transaction"] ?? null) !== null ||
                    ($payout["reversed_by"] ?? null) !== null ||
                    strtoupper($payout["currency"] ?? "") !== $s["currency"]
                ) {
                    throw new DomainException();
                }
                $s["kind"] = "payout";
                $s["source_id"] = $s["payout_id"] = $source;
                $s["payout_minor"] = $payout["amount"];
            } else {
                throw new DomainException();
            }
            if ($kind === "payout" && $s["payout_id"] !== $reference) {
                throw new DomainException();
            }
            SettlementSchema::source($s);
            return $s;
        } catch (\Throwable) {
            // Provider errors can contain credentials, cardholder data or upstream bodies.
            throw new DomainException(
                "The provider item could not be verified for this reconciliation.",
            );
        }
    }
}
