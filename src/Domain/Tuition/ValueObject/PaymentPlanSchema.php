<?php

declare(strict_types=1);

namespace Domain\Tuition\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\ValueObject\EntityId;

final class PaymentPlanSchema
{
    public const array SOURCES = [
        "term_tuition",
        "term_fee",
        "section_fee",
        "credit_fee",
    ];

    public static function template(array $d): void
    {
        LedgerSchema::keys($d, ["name", "currency", "sources", "periods"]);
        TuitionSchema::text($d["name"], 191);
        new Money(0, $d["currency"]);
        if (
            !array_is_list($d["sources"]) ||
            $d["sources"] === [] ||
            count($d["sources"]) > 4 ||
            count(array_unique($d["sources"])) !== count($d["sources"]) ||
            array_diff($d["sources"], self::SOURCES) !== [] ||
            !array_is_list($d["periods"]) ||
            count($d["periods"]) < 1 ||
            count($d["periods"]) > 12
        ) {
            throw new \InvalidArgumentException(
                "Select eligible invoice charges and one to twelve installments.",
            );
        }
        $day = -366;
        $sum = 0;
        foreach ($d["periods"] as $p) {
            LedgerSchema::keys($p, ["due_day", "basis_points"]);
            if (
                !is_int($p["due_day"]) ||
                $p["due_day"] <= $day ||
                $p["due_day"] > 3650 ||
                !is_int($p["basis_points"]) ||
                $p["basis_points"] < 1 ||
                $p["basis_points"] > 10000
            ) {
                throw new \InvalidArgumentException(
                    "Use ascending installment days and positive percentages.",
                );
            }
            $day = $p["due_day"];
            $sum += $p["basis_points"];
        }
        if ($sum !== 10000) {
            throw new \InvalidArgumentException(
                "Installment percentages must total exactly 100 percent.",
            );
        }
    }

    public static function assignment(array $d): void
    {
        LedgerSchema::keys($d, ["schedule_id", "template_id"]);
        new EntityId($d["schedule_id"]);
        if ($d["template_id"] !== null) {
            new EntityId($d["template_id"]);
        }
    }

    public static function installments(
        array $rows,
        string $currency,
        int $total,
    ): void {
        if (!array_is_list($rows) || count($rows) < 1 || count($rows) > 12) {
            throw new \InvalidArgumentException(
                "Use one to twelve dated installment amounts.",
            );
        }
        $date = "";
        $sum = 0;
        foreach ($rows as $r) {
            LedgerSchema::keys($r, ["due_on", "minor"]);
            RefundSchema::date($r["due_on"]);
            if (
                $r["due_on"] <= $date ||
                !is_int($r["minor"]) ||
                $r["minor"] < 1
            ) {
                throw new \InvalidArgumentException(
                    "Use ascending dates and positive installment amounts.",
                );
            }
            new Money($r["minor"], $currency);
            $date = $r["due_on"];
            $sum += $r["minor"];
        }
        if ($sum !== $total || $total < 1 || $total > Money::MAX_MINOR) {
            throw new \InvalidArgumentException(
                "Installment amounts must equal the reviewed outstanding eligible balance.",
            );
        }
    }

    public static function distribute(
        array $template,
        string $anchor,
        int $minor,
    ): array {
        self::template($template);
        RefundSchema::date($anchor);
        $rows = [];
        $allocated = 0;
        $last = count($template["periods"]) - 1;
        foreach ($template["periods"] as $i => $p) {
            $part =
            $i === $last
            ? $minor - $allocated
            : intdiv($minor * $p["basis_points"], 10000);
            $allocated += $part;
            if ($part > 0) {
                $rows[] = [
                    "due_on" => new \DateTimeImmutable($anchor)
                        ->modify(sprintf("%+d days", $p["due_day"]))
                        ->format("Y-m-d"),
                    "minor" => $part,
                ];
            }
        }
        self::installments($rows, $template["currency"], $minor);
        return $rows;
    }

    public static function request(array $d): void
    {
        LedgerSchema::keys($d, [
            "bill_id",
            "account_id",
            "request_id",
            "status",
            "installment_count",
            "first_due_on",
            "note",
            "decision_note",
            "plan_event_id",
        ]);
        foreach (["bill_id", "account_id", "request_id"] as $k) {
            new EntityId($d[$k]);
        }
        RefundSchema::date($d["first_due_on"]);
        if (
            !in_array(
                $d["status"],
                ["pending", "accepted", "declined"],
                true,
            ) ||
            !is_int($d["installment_count"]) ||
            $d["installment_count"] < 1 ||
            $d["installment_count"] > 12 ||
            !is_string($d["note"]) ||
            preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $d["note"]) ||
            mb_strlen($d["note"]) > 2000 ||
            !is_string($d["decision_note"]) ||
            mb_strlen($d["decision_note"]) > 2000 ||
            ($d["status"] === "accepted") !== ($d["plan_event_id"] !== null)
        ) {
            throw new \InvalidArgumentException(
                "Request one to twelve installments with a preferred first date and a short note.",
            );
        }
        if ($d["plan_event_id"] !== null) {
            new EntityId($d["plan_event_id"]);
        }
    }

    public static function plan(array $d): void
    {
        LedgerSchema::keys($d, [
            "status",
            "bill_id",
            "account_id",
            "currency",
            "template",
            "assignment_event_id",
            "sources",
            "account_position",
            "bill_version",
            "balance_minor",
            "remaining_minor",
            "installments",
            "supersedes",
        ]);
        foreach (["bill_id", "account_id"] as $k) {
            new EntityId($d[$k]);
        }
        foreach (["assignment_event_id", "supersedes"] as $k) {
            if ($d[$k] !== null) {
                new EntityId($d[$k]);
            }
        }
        if (
            !in_array($d["status"], ["active", "cancelled"], true) ||
            !is_int($d["account_position"]) ||
            $d["account_position"] < 1 ||
            !is_int($d["bill_version"]) ||
            $d["bill_version"] < 1 ||
            !is_int($d["remaining_minor"]) ||
            $d["remaining_minor"] < 1
        ) {
            throw new \InvalidArgumentException(
                "Retain the exact account and invoice sources for the plan.",
            );
        }
        new Money($d["balance_minor"], $d["currency"]);
        LedgerSchema::keys($d["template"], ["id", "event_id", "definition"]);
        new EntityId($d["template"]["id"]);
        new EntityId($d["template"]["event_id"]);
        self::template($d["template"]["definition"]);
        if ($d["template"]["definition"]["currency"] !== $d["currency"]) {
            throw new \InvalidArgumentException();
        }
        self::installments(
            $d["installments"],
            $d["currency"],
            $d["remaining_minor"],
        );
        if (
            !array_is_list($d["sources"]) ||
            count($d["sources"]) < 1 ||
            count($d["sources"]) > 100
        ) {
            throw new \InvalidArgumentException(
                "Review at most one hundred invoice charges.",
            );
        }
        $seen = [];
        $total = 0;
        foreach ($d["sources"] as $s) {
            LedgerSchema::keys($s, [
                "source_id",
                "invoice_id",
                "name",
                "minor",
            ]);
            new EntityId($s["source_id"]);
            new EntityId($s["invoice_id"]);
            TuitionSchema::text($s["name"], 400);
            if (
                isset($seen[$s["source_id"]]) ||
                !is_int($s["minor"]) ||
                $s["minor"] < 1
            ) {
                throw new \InvalidArgumentException();
            }
            new Money($s["minor"], $d["currency"]);
            $seen[$s["source_id"]] = true;
            $total += $s["minor"];
        }
        if (
            $d["remaining_minor"] !== min($total, max(0, $d["balance_minor"]))
        ) {
            throw new \InvalidArgumentException();
        }
    }
}
