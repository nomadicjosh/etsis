<?php

declare(strict_types=1);

namespace Domain\Payments\Service;

use Domain\Finance\Repository\AccountRepository;
use Domain\Finance\ValueObject\AccountId;
use Domain\Portal\Repository\PaymentRepository;
use Domain\ServiceFee\Service\ServiceFeeLedger;
use Domain\Shared\ValueObject\EntityId;
use DomainException;

/** No student mutation. Verify the original captured receipt before recognizing its processor cost. */
final readonly class SettlementPaymentSource
{
    public function __construct(
        private PaymentRepository $payments,
        private AccountRepository $accounts,
        private ServiceFeeLedger $fees,
        private GatewayConfiguration $configuration,
    ) {
    }

    public function clearing(array $source): ?array
    {
        if ($source["kind"] !== "payment_fee") {
            return null;
        }
        $p =
        $this->payments->find(new EntityId($source["payment_id"])) ??
        throw new DomainException();
        $receipt = \Domain\Finance\ValueObject\GatewayReceipt::fromConnection(
            $this->configuration->binding($p)["connection"],
        );
        $r = $receipt->values();
        if (
            $p["status"] !== "paid" ||
            $r["merchant"] !== $source["merchant"] ||
            $r["live"] !== $source["live"] ||
            $p["currency"] !== $source["currency"]
        ) {
            throw new DomainException(
                "The item does not match a recorded SIS payment.",
            );
        }
        if ($p["purpose"] === "account") {
            $root = $this->accounts->get(new AccountId($p["account_id"]));
            $capture = $root->captures()[$p["id"]] ?? null;
            $entry = $root->entry(new EntityId($p["id"]));
            $minor =
            ($entry["type"] ?? null) === "payment" ? $entry["minor"] : null;
        } else {
            $root = $this->fees->load(new EntityId($p["fee_id"]));
            $capture = $root->captures()[$p["id"]] ?? null;
            $minor = $root->state()["payments"][$p["id"]]["minor"] ?? null;
        }
        if (
            ($capture["state"] ?? null) !== "paid" ||
            $capture["received_minor"] !== $source["gross_minor"] ||
            $minor !== $source["gross_minor"] ||
            $capture["plan"]["intent"] !== $source["intent"]
        ) {
            throw new DomainException(
                "The provider item is not the original posted capture.",
            );
        }
        return $r["asset"];
    }
}
