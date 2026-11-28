<?php

declare(strict_types=1);

namespace Infrastructure\Payments;

use Domain\Payments\Service\ProcessorStatementGateway;
use Domain\Payments\ValueObject\SettlementSchema;
use Domain\Finance\ValueObject\Money;
use DomainException;
use Stripe\HttpClient\ClientInterface;
use Stripe\HttpClient\CurlClient;
use Stripe\Stripe;
use Stripe\StripeClient;

use function Codefy\Framework\Helpers\trans;

/** No expansions, auto-pagination, writes or upstream bodies in returned artifacts. */
final readonly class StripeProcessorStatementGateway implements ProcessorStatementGateway
{
    public function __construct(private ?ClientInterface $transport = null)
    {
    }

    public function page(
        #[\SensitiveParameter] array $connection,
        string $payout,
        ?string $after = null,
    ): array {
        try {
            SettlementSchema::providerId($payout, "po");
            if ($after !== null) {
                SettlementSchema::providerId($after, "txn");
            }
            $http = new CurlClient();
            $http->setTimeout(6);
            $http->setConnectTimeout(2);
            \Stripe\ApiRequestor::setHttpClient($this->transport ?? $http);
            Stripe::setEnableTelemetry(false);
            Stripe::setMaxNetworkRetries(0);
            $client = new StripeClient($connection["secret"]);
            $deadline = microtime(true) + 18;
            $read = static function (callable $request) use ($deadline): array {
                if (microtime(true) >= $deadline) {
                    throw new DomainException();
                }
                $value = $request()->toArray();
                if (strlen(json_encode($value, JSON_THROW_ON_ERROR)) > 262144) {
                    throw new DomainException();
                }
                return $value;
            };
            $account = $read(static fn() => $client->accounts->retrieve());
            $p = $read(static fn() => $client->payouts->retrieve($payout));
            if (
                $account["id"] !== $connection["merchant"] ||
                $p["id"] !== $payout ||
                $p["object"] !== "payout" ||
                $p["automatic"] !== true ||
                $p["livemode"] !== $connection["live"] ||
                $p["status"] !== "paid" ||
                $p["type"] !== "bank_account" ||
                $p["reconciliation_status"] !== "completed" ||
                ($p["failure_balance_transaction"] ?? null) !== null ||
                ($p["reversed_by"] ?? null) !== null ||
                strtoupper($p["currency"]) !== $connection["currency"] ||
                !is_int($p["amount"]) ||
                $p["amount"] < 1 ||
                $p["amount"] > Money::MAX_MINOR
            ) {
                throw new DomainException();
            }
            SettlementSchema::providerId($p["balance_transaction"], "txn");
            $params = ["payout" => $payout, "limit" => 50];
            if ($after !== null) {
                $params["starting_after"] = $after;
            }
            $page = $read(
                static fn() => $client->balanceTransactions->all($params),
            );
            if (
                $page["object"] !== "list" ||
                !is_bool($page["has_more"]) ||
                !array_is_list($page["data"]) ||
                count($page["data"]) > 50 ||
                ($page["has_more"] && count($page["data"]) === 0)
            ) {
                throw new DomainException();
            }
            $rows = [];
            foreach ($page["data"] as $tx) {
                SettlementSchema::providerId($tx["id"], "txn");
                $type = $tx["type"];
                $source = $tx["source"];
                if (
                    $tx["object"] !== "balance_transaction" ||
                    $tx["status"] !== "available" ||
                    strtoupper($tx["currency"]) !== $connection["currency"] ||
                    !is_string($type) ||
                    preg_match('/^[a-z_]{1,64}$/D', $type) !== 1 ||
                    ($source !== null &&
                        (!is_string($source) ||
                            preg_match('/^[a-zA-Z0-9_]{1,191}$/D', $source) !==
                                1))
                ) {
                    throw new DomainException();
                }
                foreach (
                    ["amount", "fee", "net", "created", "available_on"] as $field
                ) {
                    if (
                        !is_int($tx[$field]) ||
                        abs($tx[$field]) >
                            ($field === "created" || $field === "available_on"
                                ? 4102444800
                                : Money::MAX_MINOR)
                    ) {
                        throw new DomainException();
                    }
                }
                if (
                    $tx["created"] < 1 ||
                    $tx["available_on"] < 1 ||
                    $tx["net"] !== $tx["amount"] - $tx["fee"] ||
                    $tx["id"] === $p["balance_transaction"]
                ) {
                    throw new DomainException();
                }
                $rows[] = [
                    "transaction_id" => $tx["id"],
                    "source_id" => $source,
                    "type" => $type,
                    "currency" => $connection["currency"],
                    "gross_minor" => $tx["amount"],
                    "fee_minor" => $tx["fee"],
                    "net_minor" => $tx["net"],
                    "created_on" => gmdate("Y-m-d", $tx["created"]),
                    "available_on" => gmdate("Y-m-d", $tx["available_on"]),
                    "converted" => ($tx["exchange_rate"] ?? null) !== null,
                ];
            }
            return [
                "payout" => [
                    "provider" => "stripe",
                    "merchant" => $connection["merchant"],
                    "live" => $connection["live"],
                    "payout_id" => $payout,
                    "transaction_id" => $p["balance_transaction"],
                    "currency" => $connection["currency"],
                    "amount_minor" => $p["amount"],
                ],
                "rows" => $rows,
                "more" => $page["has_more"],
            ];
        } catch (\Throwable) {
            throw new DomainException(
                trans("The automatic payout inventory could not be verified."),
            );
        }
    }
}
