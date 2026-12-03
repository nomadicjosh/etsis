<?php

declare(strict_types=1);

namespace Domain\Tuition\ValueObject;

use DateTimeImmutable;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\ValueObject\EntityId;

final class RefundSchema
{
    public static function policy(array $d): void
    {
        LedgerSchema::keys($d, ["name", "periods", "sources"]);
        TuitionSchema::text($d["name"], 191);
        if (
            !array_is_list($d["periods"]) ||
            count($d["periods"]) < 1 ||
            count($d["periods"]) > 12 ||
            !array_is_list($d["sources"]) ||
            $d["sources"] === [] ||
            count($d["sources"]) > 4 ||
            count(array_unique($d["sources"])) !== count($d["sources"]) ||
            array_diff($d["sources"], [
                "term_tuition",
                "section_fee",
                "credit_fee",
                "term_fee",
            ]) !== []
        ) {
            throw new \InvalidArgumentException(
                "Choose eligible invoice charges and one to twelve dated periods.",
            );
        }
        $previous = -366;
        $percent = 10000;
        foreach ($d["periods"] as $p) {
            LedgerSchema::keys($p, ["through_day", "basis_points"]);
            if (
                !is_int($p["through_day"]) ||
                $p["through_day"] <= $previous ||
                $p["through_day"] > 3650 ||
                !is_int($p["basis_points"]) ||
                $p["basis_points"] < 0 ||
                $p["basis_points"] > $percent
            ) {
                throw new \InvalidArgumentException(
                    "Use ascending inclusive days and nonincreasing percentages.",
                );
            }
            $previous = $p["through_day"];
            $percent = $p["basis_points"];
        }
    }

    /** Use validated original invoice lines and their retained academic-credit basis. */
    public static function eligibleMinor(array $line, array $courses, string $enrollment, bool $early): int
    {
        if (in_array($line["source"], ["term_tuition", "term_fee"], true)) {
            $credits = array_sum(array_column($courses, "credits_milli"));
            // Amounts <= 2 billion and course credits <= 999,999 keep the product exact in a 64-bit integer.
            return $credits > 0 ? intdiv(
                $line["minor"] * ($courses[$enrollment]["credits_milli"] ?? 0) + intdiv($credits, 2),
                $credits,
            ) : 0;
        }
        // Early drop already reverses the course-linked charge independently of this policy.
        return !$early && $line["enrollment_id"] === $enrollment ? $line["minor"] : 0;
    }

    public static function assignment(array $d): void
    {
        LedgerSchema::keys($d, ["scope", "scope_id", "mode", "policy_id"]);
        if (
            !in_array($d["scope"], ["account", "schedule"], true) ||
            !in_array($d["mode"], ["policy", "manual", "inherit"], true) ||
            ($d["scope"] === "schedule" && $d["mode"] === "inherit") ||
            ($d["mode"] === "policy") !== ($d["policy_id"] !== null)
        ) {
            throw new \InvalidArgumentException(
                "Choose an explicit policy, manual handling or account inheritance.",
            );
        }
        new EntityId($d["scope_id"]);
        if ($d["policy_id"] !== null) {
            new EntityId($d["policy_id"]);
        }
    }
    public static function date(string $date): void
    {
        $d = DateTimeImmutable::createFromFormat("!Y-m-d", $date);
        if ($d === false || $d->format("Y-m-d") !== $date) {
            throw new \InvalidArgumentException("Use a calendar date.");
        }
    }
    public static function percent(
        array $policy,
        string $anchor,
        string $effective,
    ): int {
        self::policy($policy);
        self::date($anchor);
        self::date($effective);
        $days = (int) new DateTimeImmutable($anchor)
            ->diff(new DateTimeImmutable($effective))
            ->format("%r%a");
        foreach ($policy["periods"] as $p) {
            if ($days <= $p["through_day"]) {
                return $p["basis_points"];
            }
        }
        return 0;
    }
    public static function proposal(array $d): void
    {
        LedgerSchema::keys($d, [
            "id",
            "enrollment_id",
            "drop_operation_id",
            "effective_on",
            "anchor_on",
            "section_label",
            "early",
            "policy",
            "currency",
            "lines",
        ]);
        foreach (["id", "enrollment_id", "drop_operation_id"] as $k) {
            new EntityId($d[$k]);
        }
        self::date($d["effective_on"]);
        self::date($d["anchor_on"]);
        TuitionSchema::text($d["section_label"], 191);
        new Money(0, $d["currency"]);
        if (!is_bool($d["early"])) {
            throw new \InvalidArgumentException();
        }
        LedgerSchema::keys($d["policy"], [
            "id",
            "event_id",
            "assignment_id",
            "assignment_event_id",
            "definition",
        ]);
        foreach (
            ["id", "event_id", "assignment_id", "assignment_event_id"] as $k
        ) {
            new EntityId($d["policy"][$k]);
        }
        self::policy($d["policy"]["definition"]);
        if (!array_is_list($d["lines"]) || count($d["lines"]) > 100) {
            throw new \InvalidArgumentException();
        }
        $seen = [];
        foreach ($d["lines"] as $l) {
            LedgerSchema::keys($l, [
                "source_id",
                "invoice_id",
                "name",
                "original_minor",
                "eligible_minor",
                "credited_minor",
                "reserved_minor",
                "offset_minor",
                "minor",
            ]);
            new EntityId($l["source_id"]);
            new EntityId($l["invoice_id"]);
            TuitionSchema::text($l["name"], 191);
            foreach (
                [
                    "original_minor",
                    "eligible_minor",
                    "credited_minor",
                    "reserved_minor",
                    "offset_minor",
                    "minor",
                ] as $k
            ) {
                if (
                    !is_int($l[$k]) ||
                    $l[$k] < 0 ||
                    $l[$k] > Money::MAX_MINOR
                ) {
                    throw new \InvalidArgumentException();
                }
            }
            $target = intdiv(
                $l["eligible_minor"] *
                    self::percent(
                        $d["policy"]["definition"],
                        $d["anchor_on"],
                        $d["effective_on"],
                    ) +
                    5000,
                10000,
            );
            if (
                isset($seen[$l["source_id"]]) ||
                $l["eligible_minor"] > $l["original_minor"] ||
                $l["offset_minor"] > min($target, $l["credited_minor"]) ||
                $l["minor"] !==
                    min(
                        max(0, $target - $l["offset_minor"]),
                        max(
                            0,
                            $l["original_minor"] -
                                $l["credited_minor"] -
                                $l["reserved_minor"],
                        ),
                    )
            ) {
                throw new \InvalidArgumentException(
                    "Retain bounded original-charge refund evidence.",
                );
            }
            $seen[$l["source_id"]] = true;
        }
    }
    public static function decision(array $d): void
    {
        LedgerSchema::keys($d, ["case_id", "enrollment_id", "action", "lines"]);
        new EntityId($d["case_id"]);
        new EntityId($d["enrollment_id"]);
        if (
            !in_array($d["action"], ["approve", "decline"], true) ||
            !array_is_list($d["lines"]) ||
            count($d["lines"]) > 100
        ) {
            throw new \InvalidArgumentException();
        }
        foreach ($d["lines"] as $l) {
            LedgerSchema::keys($l, ["source_id", "minor"]);
            new EntityId($l["source_id"]);
            if (
                !is_int($l["minor"]) ||
                $l["minor"] < 0 ||
                $l["minor"] > Money::MAX_MINOR ||
                ($d["action"] === "decline" && $l["minor"] !== 0)
            ) {
                throw new \InvalidArgumentException();
            }
        }
    }
}
