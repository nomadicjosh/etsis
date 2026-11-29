<?php

declare(strict_types=1);

namespace Domain\Payments\ValueObject;

use Domain\Finance\LedgerLine;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Finance\ValueObject\Money;
use Domain\Gradebook\ValueObject\PublishedGradeId;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

final class SettlementSchema
{
    public static function providerId(mixed $value, string $prefix): void
    {
        if (
            !is_string($value) ||
            preg_match("/^" . $prefix . '_[A-Za-z0-9_]{1,180}$/D', $value) !== 1
        ) {
            throw new InvalidArgumentException(
                "Use an exact provider reference.",
            );
        }
    }

    public static function source(array $s): void
    {
        LedgerSchema::keys($s, [
            "provider",
            "merchant",
            "live",
            "transaction_id",
            "source_id",
            "kind",
            "currency",
            "gross_minor",
            "fee_minor",
            "net_minor",
            "created_on",
            "available_on",
            "payment_id",
            "intent",
            "payout_id",
            "payout_minor",
        ]);
        self::providerId($s["merchant"], "acct");
        self::providerId($s["transaction_id"], "txn");
        foreach (["created_on", "available_on"] as $field) {
            self::date($s[$field]);
        }
        foreach (
            ["gross_minor", "fee_minor", "net_minor", "payout_minor"] as $field
        ) {
            if (!is_int($s[$field])) {
                throw new InvalidArgumentException();
            }
            new Money($s[$field], $s["currency"]);
        }
        if (
            $s["provider"] !== "stripe" ||
            !is_bool($s["live"]) ||
            $s["gross_minor"] - $s["fee_minor"] !== $s["net_minor"] ||
            !in_array(
                $s["kind"],
                ["payment_fee", "provider_fee", "payout"],
                true,
            )
        ) {
            throw new InvalidArgumentException(
                "The provider balance amounts do not agree.",
            );
        }
        if ($s["kind"] === "payment_fee") {
            new EntityId($s["payment_id"]);
            self::providerId($s["source_id"], "ch");
            self::providerId($s["intent"], "pi");
            if (
                $s["gross_minor"] <= 0 ||
                $s["payout_id"] !== null ||
                $s["payout_minor"] !== 0
            ) {
                throw new InvalidArgumentException();
            }
        } elseif ($s["payment_id"] !== null || $s["intent"] !== null) {
            throw new InvalidArgumentException();
        }
        if ($s["kind"] === "payout") {
            self::providerId($s["payout_id"], "po");
            if (
                $s["source_id"] !== $s["payout_id"] ||
                $s["payout_minor"] <= 0 ||
                $s["gross_minor"] !== -$s["payout_minor"]
            ) {
                throw new InvalidArgumentException();
            }
        } elseif ($s["payout_id"] !== null || $s["payout_minor"] !== 0) {
            throw new InvalidArgumentException();
        }
        if (
            $s["kind"] === "provider_fee" &&
            ($s["source_id"] !== null || $s["net_minor"] === 0)
        ) {
            throw new InvalidArgumentException();
        }
    }

    public static function id(array $s): EntityId
    {
        return PublishedGradeId::forVersion(
            new EntityId("00000000000000000000000001"),
            "processor-settlement:" .
                LedgerSchema::hash([
                    $s["provider"],
                    $s["merchant"],
                    $s["live"],
                    $s["transaction_id"],
                ]),
        );
    }

    public static function date(mixed $value): void
    {
        $date = is_string($value)
        ? \DateTimeImmutable::createFromFormat("!Y-m-d", $value)
        : false;
        if ($date === false || $date->format("Y-m-d") !== $value) {
            throw new InvalidArgumentException(
                "Choose an explicit accounting date.",
            );
        }
    }

    public static function definition(array $d): void
    {
        LedgerSchema::keys($d, [
            "source",
            "connection_id",
            "connection_version",
            "asset",
            "expense",
            "bank",
            "posted_on",
            "bank_reference",
            "journal_id",
            "action",
            "reverses",
            ...(array_key_exists('existing_journal', $d) ? ['existing_journal'] : []),
        ]);
        if (array_key_exists('existing_journal', $d)) {
            $j = $d['existing_journal'];
            LedgerSchema::keys($j, ['event_id', 'link_version', 'reference',
                ...(isset($j['allocation']) ? ['allocation'] : [])]);
            if (isset($j['allocation'])) {
                JournalAllocations::lines($j['allocation']);
                if (LedgerSchema::hash($j['allocation']) !== LedgerSchema::hash(JournalAllocations::expected($d))) {
                    throw new InvalidArgumentException();
                }
            }
            new EntityId($j['event_id']);
            if (
                $d['journal_id'] === null ||
                !is_int($j['link_version']) ||
                $j['link_version'] < 1 ||
                $j['link_version'] > 63 ||
                (!isset($j['allocation']) &&
                $j['link_version'] % 2 !== 1) ||
                !is_string($j['reference']) ||
                preg_match('/^[A-Z0-9][A-Z0-9._\\/-]{0,79}$/D', $j['reference']) !== 1
            ) {
                throw new InvalidArgumentException();
            }
        }
        self::source($d["source"]);
        new EntityId($d["connection_id"]);
        self::date($d["posted_on"]);
        if (
            !is_int($d["connection_version"]) ||
            $d["connection_version"] < 1 ||
            !in_array($d["action"], ["reconcile", "correct"], true) ||
            ($d["action"] === "correct") !== ($d["reverses"] !== null)
        ) {
            throw new InvalidArgumentException();
        }
        if ($d["reverses"] !== null) {
            new EntityId($d["reverses"]);
        }
        $currency = $d["source"]["currency"];
        foreach (
            ["asset" => "asset", "expense" => "expense", "bank" => "asset"] as $key => $kind
        ) {
            $a = $d[$key];
            if ($a === null && $key !== "asset") {
                continue;
            }
            LedgerSchema::keys($a, ["id", "code", "title", "currency", "kind"]);
            new EntityId($a["id"]);
            if (
                $a["kind"] !== $kind ||
                $a["currency"] !== $currency ||
                !is_string($a["code"]) ||
                !is_string($a["title"]) ||
                trim($a["code"]) === "" ||
                trim($a["title"]) === ""
            ) {
                throw new InvalidArgumentException();
            }
        }
        if (
            ($d["source"]["kind"] === "payout") !== ($d["bank"] !== null) ||
            ($d["source"]["kind"] === "payout") !==
                ($d["bank_reference"] !== null)
        ) {
            throw new InvalidArgumentException();
        }
        if (
            $d["bank_reference"] !== null &&
            (!is_string($d["bank_reference"]) ||
                trim($d["bank_reference"]) === "" ||
                mb_strlen($d["bank_reference"]) > 191 ||
                preg_match('/[\x00-\x1f\x7f]/', $d["bank_reference"]))
        ) {
            throw new InvalidArgumentException(
                "Retain the matched bank entry reference.",
            );
        }
        $fee = self::cost($d["source"]);
        if (
            ($fee !== 0) !== ($d["expense"] !== null) ||
            ($d["bank"]["id"] ?? null) === $d["asset"]["id"] ||
            ($fee !== 0 || $d["bank"] !== null) !== ($d["journal_id"] !== null)
        ) {
            throw new InvalidArgumentException();
        }
        if ($d["journal_id"] !== null) {
            new EntityId($d["journal_id"]);
        }
    }

    public static function cost(array $s): int
    {
        return $s["kind"] === "provider_fee"
        ? -$s["net_minor"]
        : $s["fee_minor"];
    }

    /** Gross student receipts are already posted. Only costs/credits and bank movement belong here. */
    public static function lines(array $d): array
    {
        $fee = self::cost($d["source"]);
        $bank = $d["source"]["payout_minor"];
        $amounts = [];
        if ($fee !== 0) {
            $amounts[$d["expense"]["id"]] = $fee;
        }
        if ($bank !== 0) {
            $amounts[$d["bank"]["id"]] = $bank;
        }
        $amounts[$d["asset"]["id"]] = -$fee - $bank;
        $sign = $d["action"] === "correct" ? -1 : 1;
        $lines = [];
        foreach ($amounts as $id => $minor) {
            if ($minor !== 0) {
                $lines[] = new LedgerLine(
                    new EntityId($id),
                    new Money($sign * $minor, $d["source"]["currency"]),
                );
            }
        }
        return $lines;
    }
}
