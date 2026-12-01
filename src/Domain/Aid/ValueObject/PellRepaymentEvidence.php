<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Actual institution-held agreements and settled student-cash evidence, separate from federal returns. */
final class PellRepaymentEvidence
{
    public const array KINDS = [
        "repayment_plan",
        "repayment_receipt",
        "repayment_review",
        "void_pell_plan",
        "void_pell_receipt",
    ];

    public static function catalog(int $year): array
    {
        PellOverpaymentRules::catalog($year);
        return [
            "year" => $year,
            "edition" => "fsa-2026-2027-pell-repayment-evidence-2026-12-01",
            "reviewed_on" => "2026-12-01",
            "method" => "institution_held_external_agreement_and_student_cash",
            "maximum_months" => 24,
            "reference" =>
                "https://www.ecfr.gov/current/title-34/section-668.35",
        ];
    }

    public static function fields(string $kind): array
    {
        return [
            "kind",
            "id",
            "on",
            "reference",
            "qualified",
            ...match ($kind) {
                "repayment_plan" => [
                    "principal_minor",
                    "resolution_start",
                    "resolve_by",
                    "schedule",
                    "scope_qualified",
                    "agreement_qualified",
                    "balance_qualified",
                ],
                "repayment_receipt" => [
                    "plan_id",
                    "amount_minor",
                    "source_reference",
                    "cash_reference",
                    "settled_qualified",
                    "replaces_id",
                ],
                "repayment_review" => ["plan_id", "outcome"],
                "void_pell_plan" => ["plan_id"],
                "void_pell_receipt" => ["receipt_id"],
                default => throw new \InvalidArgumentException(),
            },
        ];
    }

    public static function apply(
        array $d,
        array $input,
        array $position,
        string $today,
    ): array {
        LedgerSchema::keys($input, self::fields($input["kind"]));
        $fact = $input;
        if ($input["kind"] === "repayment_plan") {
            if (
                $d["withdrawn"] ||
                $d["result"]["status"] !== "repayment_review"
            ) {
                throw new \InvalidArgumentException(
                    trans(
                        "Use a current positive student-responsibility assessment.",
                    ),
                );
            }
            $fact += [
                "basis" => $position,
                "rules" => self::catalog($d["year"]),
                "currency" => "USD",
            ];
        }
        $rows = [...$d["repayments"] ?? [], $fact];
        self::state($rows);
        if ($input["on"] > $today) {
            throw new \InvalidArgumentException(
                trans(
                    "Record an actual completed action, not a future observation.",
                ),
            );
        }
        return array_replace($d, [
            "repayments" => $rows,
            "action_on" => $today,
        ]);
    }

    private static function money(mixed $amount): void
    {
        if (!is_int($amount) || $amount < 1 || $amount > 11999999880) {
            throw new \InvalidArgumentException();
        }
    }

    private static function twoYears(string $date): string
    {
        $year = (int) substr($date, 0, 4) + 2;
        $month = (int) substr($date, 5, 2);
        $day = (int) substr($date, 8, 2);
        if (!checkdate($month, $day, $year)) {
            --$day;
        }
        return sprintf("%04d-%02d-%02d", $year, $month, $day);
    }

    public static function state(array $rows): array
    {
        if (!array_is_list($rows) || count($rows) > 64) {
            throw new \InvalidArgumentException();
        }
        $plans = $receipts = $ids = $replacements = [];
        $anchor = null;
        foreach ($rows as $row) {
            $kind = $row["kind"] ?? "";
            LedgerSchema::keys($row, [
                ...self::fields($kind),
                ...$kind === "repayment_plan"
                    ? ["basis", "rules", "currency"]
                    : [],
            ]);
            new EntityId($row["id"]);
            EligibilityRules::date($row["on"]);
            AttendanceCosts::text($row["reference"], 200);
            if (isset($ids[$row["id"]]) || $row["qualified"] !== true) {
                throw new \InvalidArgumentException();
            }
            $ids[$row["id"]] = true;
            if ($kind === "repayment_plan") {
                self::money($row["principal_minor"]);
                EligibilityRules::date($row["resolution_start"]);
                EligibilityRules::date($row["resolve_by"]);
                LedgerSchema::keys($row["basis"], [
                    "version",
                    "event_id",
                    "source_hash",
                ]);
                new EntityId($row["basis"]["event_id"]);
                if (
                    count($plans) >= 8 ||
                    $row["currency"] !== "USD" ||
                    !is_int($row["basis"]["version"]) ||
                    $row["basis"]["version"] < 1 ||
                    $row["basis"]["version"] > 64 ||
                    !is_string($row["basis"]["source_hash"]) ||
                    preg_match(
                        '/^[a-f0-9]{64}$/D',
                        $row["basis"]["source_hash"],
                    ) !== 1 ||
                    LedgerSchema::hash($row["rules"]) !==
                        LedgerSchema::hash(self::catalog(2026)) ||
                    $row["scope_qualified"] !== true ||
                    $row["agreement_qualified"] !== true ||
                    $row["balance_qualified"] !== true ||
                    $row["resolution_start"] > $row["on"] ||
                    $row["resolve_by"] < $row["on"] ||
                    $row["resolve_by"] >
                        self::twoYears($row["resolution_start"]) ||
                    ($anchor !== null && $row["resolution_start"] > $anchor) ||
                    !is_array($row["schedule"]) ||
                    !array_is_list($row["schedule"]) ||
                    count($row["schedule"]) < 1 ||
                    count($row["schedule"]) > 24
                ) {
                    throw new \InvalidArgumentException(
                        trans(
                            "Qualify the agreement, balance and original resolution period.",
                        ),
                    );
                }
                foreach ($plans as $prior) {
                    if (!$prior["voided"] && $prior["status"] !== "ended") {
                        throw new \InvalidArgumentException(
                            trans(
                                "Review the existing agreement before recording another.",
                            ),
                        );
                    }
                }
                $anchor = $row["resolution_start"];
                $total = 0;
                $previous = null;
                foreach ($row["schedule"] as $installment) {
                    LedgerSchema::keys($installment, [
                        "due_on",
                        "amount_minor",
                    ]);
                    EligibilityRules::date($installment["due_on"]);
                    self::money($installment["amount_minor"]);
                    if (
                        $installment["due_on"] < $row["on"] ||
                        $installment["due_on"] > $row["resolve_by"] ||
                        ($previous !== null &&
                            $installment["due_on"] <= $previous)
                    ) {
                        throw new \InvalidArgumentException();
                    }
                    $total += $installment["amount_minor"];
                    $previous = $installment["due_on"];
                }
                if ($total !== $row["principal_minor"]) {
                    throw new \InvalidArgumentException(
                        trans(
                            "The retained installments must total the actual agreed principal.",
                        ),
                    );
                }
                $plans[$row["id"]] = [
                    "definition" => $row,
                    "voided" => false,
                    "status" => "agreement_recorded",
                    "reviewed_on" => null,
                    "received_minor" => 0,
                ];
                continue;
            }
            if ($kind === "void_pell_receipt") {
                $receipt =
                $receipts[$row["receipt_id"]] ??
                throw new \InvalidArgumentException();
                if (
                    $receipt["voided"] ||
                    $row["on"] < $receipt["definition"]["on"]
                ) {
                    throw new \InvalidArgumentException();
                }
                $receipts[$row["receipt_id"]]["voided"] = true;
                $plans[$receipt["definition"]["plan_id"]]["received_minor"] -=
                $receipt["definition"]["amount_minor"];
                continue;
            }
            $plan =
            $plans[$row["plan_id"]] ??
            throw new \InvalidArgumentException();
            if ($row["on"] < $plan["definition"]["on"]) {
                throw new \InvalidArgumentException();
            }
            if ($kind === "repayment_receipt") {
                self::money($row["amount_minor"]);
                AttendanceCosts::text($row["source_reference"], 200);
                AttendanceCosts::text($row["cash_reference"], 200);
                if ($row["settled_qualified"] !== true) {
                    throw new \InvalidArgumentException(
                        trans(
                            "Verify actual settled student repayment evidence.",
                        ),
                    );
                }
                foreach ($receipts as $prior) {
                    if (
                        !$prior["voided"] &&
                        trim($prior["definition"]["source_reference"]) ===
                            trim($row["source_reference"])
                    ) {
                        throw new \InvalidArgumentException(
                            trans(
                                "A repayment allocation can be counted only once.",
                            ),
                        );
                    }
                }
                if ($row["replaces_id"] !== null) {
                    new EntityId($row["replaces_id"]);
                    $old =
                    $receipts[$row["replaces_id"]] ??
                    throw new \InvalidArgumentException();
                    if (
                        !$old["voided"] ||
                        $old["definition"]["plan_id"] !== $row["plan_id"] ||
                        isset($replacements[$row["replaces_id"]])
                    ) {
                        throw new \InvalidArgumentException();
                    }
                    $chain = [];
                    $parent = $row["replaces_id"];
                    while ($parent !== null) {
                        $chain[$parent] = true;
                        $parent =
                        $receipts[$parent]["definition"]["replaces_id"];
                    }
                    foreach ($receipts as $id => $prior) {
                        if (
                            trim($prior["definition"]["source_reference"]) ===
                                trim($row["source_reference"]) &&
                            !isset($chain[$id])
                        ) {
                            throw new \InvalidArgumentException();
                        }
                    }
                    $replacements[$row["replaces_id"]] = true;
                } else {
                    foreach ($receipts as $prior) {
                        if (
                            trim($prior["definition"]["source_reference"]) ===
                            trim($row["source_reference"])
                        ) {
                            throw new \InvalidArgumentException(
                                trans(
                                    "Link the correction to its retained original receipt.",
                                ),
                            );
                        }
                    }
                }
                $net = $plan["received_minor"] + $row["amount_minor"];
                if ($net > $plan["definition"]["principal_minor"]) {
                    throw new \InvalidArgumentException(
                        trans(
                            "Resolve an excess receipt through the approved cash process.",
                        ),
                    );
                }
                $plans[$row["plan_id"]]["received_minor"] = $net;
                $receipts[$row["id"]] = [
                    "definition" => $row,
                    "voided" => false,
                ];
            } elseif ($kind === "repayment_review") {
                if (
                    !in_array(
                        $row["outcome"],
                        ["performing", "not_performing", "ended"],
                        true,
                    ) ||
                    ($plan["reviewed_on"] !== null &&
                        $row["on"] < $plan["reviewed_on"])
                ) {
                    throw new \InvalidArgumentException();
                }
                $plans[$row["plan_id"]]["status"] = $row["outcome"];
                $plans[$row["plan_id"]]["reviewed_on"] = $row["on"];
            } elseif ($kind === "void_pell_plan") {
                if ($plan["voided"]) {
                    throw new \InvalidArgumentException();
                }
                $plans[$row["plan_id"]]["voided"] = true;
            }
        }
        return ["plans" => $plans, "receipts" => $receipts];
    }

    public static function transition(?array $before, array $after): void
    {
        $old = $before["repayments"] ?? [];
        $new = $after["repayments"] ?? [];
        self::state($new);
        if ($before === null) {
            if ($new !== []) {
                throw new \InvalidArgumentException();
            }
        } elseif (LedgerSchema::hash($old) !== LedgerSchema::hash($new)) {
            if (
                count($new) !== count($old) + 1 ||
                array_slice($new, 0, count($old)) !== $old ||
                LedgerSchema::hash(
                    array_diff_key($before, [
                        "repayments" => true,
                        "action_on" => true,
                    ]),
                ) !==
                    LedgerSchema::hash(
                        array_diff_key($after, [
                            "repayments" => true,
                            "action_on" => true,
                        ]),
                    )
            ) {
                throw new \InvalidArgumentException();
            }
        }
    }

    public static function verifyHistory(
        array $history,
        array $d,
        string $today,
    ): void {
        $old =
        $history === []
        ? []
        : $history[count($history) - 1]["definition"]["repayments"] ??
        [];
        foreach ($d["repayments"] ?? [] as $index => $row) {
            if ($row["on"] > $today) {
                throw new \InvalidArgumentException();
            }
            if ($row["kind"] !== "repayment_plan") {
                continue;
            }
            $basis =
            $history[$row["basis"]["version"] - 1] ??
            throw new \InvalidArgumentException();
            $original = $basis["definition"];
            if (
                $basis["event_id"] !== $row["basis"]["event_id"] ||
                LedgerSchema::hash($original) !==
                    $row["basis"]["source_hash"] ||
                $original["withdrawn"] ||
                $original["result"]["status"] !== "repayment_review" ||
                $row["principal_minor"] > self::maximumKnownPrincipal($history, $original) ||
                $row["on"] < $original["action_on"] ||
                ($index >= count($old) &&
                    $row["basis"]["version"] !== count($history))
            ) {
                throw new \InvalidArgumentException();
            }
            $notified = false;
            foreach ($original["notices"] ?? [] as $notice) {
                $noticeBasis =
                $history[$notice["basis"]["version"] - 1]["definition"];
                if (
                    LedgerSchema::hash(
                        PellOverpaymentNotices::assessment($noticeBasis),
                    ) !==
                    LedgerSchema::hash(
                        PellOverpaymentNotices::assessment($original),
                    )
                ) {
                    continue;
                }
                $notified =
                $notified || !PellOverpaymentNotices::voided($notice);
                $summary = PellOverpaymentNotices::summary([$notice])[0];
                foreach ($summary["objections"] as $objection) {
                    if ($objection["outcome"] !== "unwarranted") {
                        throw new \InvalidArgumentException(
                            trans(
                                "Consider and resolve the actual objection first.",
                            ),
                        );
                    }
                }
            }
            if (!$notified) {
                throw new \InvalidArgumentException(
                    trans("Retain the actual applicable written notice first."),
                );
            }
        }
    }

    public static function maximumKnownPrincipal(array $history, array $d): int
    {
        $state = self::state($d['repayments'] ?? []);
        if ($state['plans'] === []) {
            return $d['result']['review_minor'];
        }
        $cash = static fn(array $s): int => array_sum(array_column($s['plans'], 'received_minor'));
        $first = array_values($state['plans'])[0]['definition'];
        $original = $history[$first['basis']['version'] - 1]['definition'] ?? throw new \InvalidArgumentException();
        $growth = max(0, $d['result']['original_minor'] - $original['result']['original_minor']);
        $ceiling = min(
            $d['result']['review_minor'],
            max(0, $original['result']['review_minor'] + $growth - $cash($state))
        );
        $plans = array_filter($state['plans'], static fn(array $plan): bool => !$plan['voided']);
        if ($plans === []) {
            return $ceiling;
        }
        $plan = array_values($plans)[count($plans) - 1]['definition'];
        $basis = $history[$plan['basis']['version'] - 1]['definition'] ?? throw new \InvalidArgumentException();
        $earlier = self::state($basis['repayments'] ?? []);
        $additionalOriginal = max(0, $d['result']['original_minor'] - $basis['result']['original_minor']);
        $room = $plan['principal_minor'] - ($cash($state) - $cash($earlier)) + $additionalOriginal;
        return min($ceiling, max(0, $room));
    }

    public static function summary(array $rows): array
    {
        $state = self::state($rows);
        $result = [];
        foreach ($state["plans"] as $id => $plan) {
            $d = $plan["definition"];
            $receipts = [];
            foreach ($state["receipts"] as $receipt) {
                if ($receipt["definition"]["plan_id"] === $id) {
                    $receipts[] = [
                        "on" => $receipt["definition"]["on"],
                        "voided" => $receipt["voided"],
                    ];
                }
            }
            $result[] = [
                "agreed_on" => $d["on"],
                "resolve_by" => $d["resolve_by"],
                "voided" => $plan["voided"],
                "status" => $plan["status"],
                "reviewed_on" => $plan["reviewed_on"],
                "receipts" => $receipts,
            ];
        }
        return $result;
    }
}
