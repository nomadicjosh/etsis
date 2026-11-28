<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Finance\ValueObject\Money;
use Domain\Payments\ValueObject\SettlementSchema;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

final class AidSchema
{
    public static function text(mixed $text, int $maximum): void
    {
        if (
            !is_string($text) ||
            trim($text) === "" ||
            $text !== trim($text) ||
            !mb_check_encoding($text, "UTF-8") ||
            mb_strlen($text) > $maximum ||
            preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $text)
        ) {
            throw new \InvalidArgumentException(trans('Enter plain text within the supported field length.'));
        }
    }

    public static function fund(array $d): void
    {
        LedgerSchema::keys($d, [
            "name",
            "currency",
            "source",
            "liability",
            "verify_enrollment",
            "active",
        ]);
        self::text($d["name"], 191);
        new Money(0, $d["currency"]);
        LedgerSchema::account($d["liability"]);
        if (
            $d["source"] !== "institutional_grant" ||
            !is_bool($d["active"]) ||
            !is_bool($d["verify_enrollment"])
        ) {
            throw new \InvalidArgumentException();
        }
    }

    public static function package(array $d): void
    {
        LedgerSchema::keys($d, [
            "account_id",
            "student_id",
            "term_id",
            "currency",
            "title",
            "terms",
            "deadline",
            "available_on",
            "lines",
            "total_minor",
            "status",
            "disbursement",
            "return",
        ]);
        foreach (["account_id", "student_id", "term_id"] as $key) {
            new EntityId($d[$key]);
        }
        self::text($d["title"], 191);
        self::text($d["terms"], 2000);
        SettlementSchema::date($d["deadline"]);
        SettlementSchema::date($d["available_on"]);
        if (
            !array_is_list($d["lines"]) ||
            count($d["lines"]) < 1 ||
            count($d["lines"]) > 10 ||
            !in_array(
                $d["status"],
                [
                    "offered",
                    "accepted",
                    "declined",
                    "cancelled",
                    "disbursed",
                    "returned",
                ],
                true,
            )
        ) {
            throw new \InvalidArgumentException();
        }
        $seen = [];
        $sum = 0;
        foreach ($d["lines"] as $line) {
            LedgerSchema::keys($line, [
                "fund_id",
                "fund_version",
                "fund_event_id",
                "fund",
                "minor",
            ]);
            new EntityId($line["fund_id"]);
            new EntityId($line["fund_event_id"]);
            self::fund($line["fund"]);
            if (
                !is_int($line["fund_version"]) ||
                $line["fund_version"] < 1 ||
                $line["fund_version"] > 64 ||
                $line["fund"]["currency"] !== $d["currency"] ||
                !$line["fund"]["active"] ||
                !is_int($line["minor"]) ||
                $line["minor"] < 1 ||
                isset($seen[$line["fund_id"]])
            ) {
                throw new \InvalidArgumentException();
            }
            $sum += $line["minor"];
            $seen[$line["fund_id"]] = true;
        }
        new Money($sum, $d["currency"]);
        if ($sum !== $d["total_minor"]) {
            throw new \InvalidArgumentException();
        }
        $paid = in_array($d["status"], ["disbursed", "returned"], true);
        if ($paid) {
            LedgerSchema::keys($d["disbursement"], [
                "posted_on",
                "reference",
                "eligibility_verified",
            ]);
            SettlementSchema::date($d["disbursement"]["posted_on"]);
            self::text($d["disbursement"]["reference"], 120);
            if (
                $d["disbursement"]["posted_on"] < $d["available_on"] ||
                $d["disbursement"]["eligibility_verified"] !== true
            ) {
                throw new \InvalidArgumentException();
            }
        } elseif ($d["disbursement"] !== null) {
            throw new \InvalidArgumentException();
        }
        if ($d["status"] === "returned") {
            LedgerSchema::keys($d["return"], ["posted_on", "event_id"]);
            SettlementSchema::date($d["return"]["posted_on"]);
            new EntityId($d["return"]["event_id"]);
            if ($d["return"]["posted_on"] < $d["disbursement"]["posted_on"]) {
                throw new \InvalidArgumentException();
            }
        } elseif ($d["return"] !== null) {
            throw new \InvalidArgumentException();
        }
    }
}
