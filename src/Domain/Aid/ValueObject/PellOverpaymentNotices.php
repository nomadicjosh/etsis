<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Qualified external written notices and consideration; never delivery, debt or eligibility automation. */
final class PellOverpaymentNotices
{
    public const array KINDS = [
        "notice",
        "delivery",
        "objection",
        "consider",
        "void_notice",
    ];

    public static function catalog(int $year): array
    {
        PellOverpaymentRules::catalog($year);
        return [
            "year" => $year,
            "edition" => "fsa-2026-2027-pell-notice-evidence-2026-12-01",
            "reviewed_on" => "2026-12-01",
            "method" => "external_written_notice_and_objection",
            "reference" =>
                "https://www.ecfr.gov/current/title-34/section-690.79",
        ];
    }

    public static function assessment(array $definition): array
    {
        return array_diff_key(
            $definition,
            array_flip(["notices", "repayments", "action_on", "withdrawn"]),
        );
    }

    public static function fields(string $kind): array
    {
        $common = ["kind", "id", "on", "reference", "qualified"];
        return [
            ...$common,
            ...match ($kind) {
                "notice" => [
                    "channel",
                    "dispatch_reference",
                    "content_qualified",
                ],
                "delivery" => ["notice_id", "outcome"],
                "objection", "void_notice" => ["notice_id"],
                "consider" => [
                    "notice_id",
                    "objection_id",
                    "outcome",
                    "information_qualified",
                ],
                default => throw new \InvalidArgumentException(),
            },
        ];
    }

    public static function apply(
        array $definition,
        array $input,
        array $position,
        string $today,
    ): array {
        LedgerSchema::keys($input, self::fields($input["kind"]));
        EligibilityRules::date($input["on"]);
        if ($input["on"] > $today) {
            throw new \InvalidArgumentException(
                trans("Record actual completed actions, not future dates."),
            );
        }
        $notices = $definition["notices"] ?? [];
        if ($input["kind"] === "notice") {
            if (
                $definition["withdrawn"] ||
                $definition["result"]["status"] !== "repayment_review"
            ) {
                throw new \InvalidArgumentException(
                    trans(
                        "A notice needs a current positive repayment assessment.",
                    ),
                );
            }
            $notices[] = [
                "id" => $input["id"],
                "basis" => $position,
                "sent_on" => $input["on"],
                "channel" => $input["channel"],
                "reference" => $input["reference"],
                "dispatch_reference" => $input["dispatch_reference"],
                "content_qualified" => $input["content_qualified"],
                "qualified" => $input["qualified"],
                "amount_minor" => $definition["result"]["review_minor"],
                "currency" => "USD",
                "rules" => self::catalog($definition["year"]),
                "actions" => [],
            ];
        } else {
            $index = array_search(
                $input["notice_id"],
                array_column($notices, "id"),
                true,
            );
            if ($index === false) {
                throw new \InvalidArgumentException();
            }
            $notices[$index]["actions"][] = array_diff_key($input, [
                "notice_id" => true,
            ]);
        }
        self::validate($notices);
        return array_replace($definition, [
            "notices" => $notices,
            "action_on" => $today,
        ]);
    }

    public static function validate(array $notices): void
    {
        if (!array_is_list($notices) || count($notices) > 8) {
            throw new \InvalidArgumentException();
        }
        $ids = $dispatches = [];
        foreach ($notices as $notice) {
            LedgerSchema::keys($notice, [
                "id",
                "basis",
                "sent_on",
                "channel",
                "reference",
                "dispatch_reference",
                "content_qualified",
                "qualified",
                "amount_minor",
                "currency",
                "rules",
                "actions",
            ]);
            self::identity($notice["id"], $ids);
            EligibilityRules::date($notice["sent_on"]);
            AttendanceCosts::text($notice["reference"], 200);
            AttendanceCosts::text($notice["dispatch_reference"], 200);
            $dispatch =
            $notice["channel"] . ":" . trim($notice["dispatch_reference"]);
            if (isset($dispatches[$dispatch])) {
                throw new \InvalidArgumentException(
                    trans("Retain one record of each actual notice dispatch."),
                );
            }
            $dispatches[$dispatch] = true;
            LedgerSchema::keys($notice["basis"], [
                "version",
                "event_id",
                "source_hash",
            ]);
            new EntityId($notice["basis"]["event_id"]);
            if (
                !is_int($notice["basis"]["version"]) ||
                $notice["basis"]["version"] < 1 ||
                $notice["basis"]["version"] > 64 ||
                !is_string($notice["basis"]["source_hash"]) ||
                preg_match(
                    '/^[a-f0-9]{64}$/D',
                    $notice["basis"]["source_hash"],
                ) !== 1 ||
                !in_array($notice["channel"], ["paper", "electronic"], true) ||
                $notice["content_qualified"] !== true ||
                $notice["qualified"] !== true ||
                !is_int($notice["amount_minor"]) ||
                $notice["amount_minor"] < 1 ||
                $notice["amount_minor"] > 11999999880 ||
                $notice["currency"] !== "USD" ||
                LedgerSchema::hash($notice["rules"]) !==
                    LedgerSchema::hash(self::catalog(2026)) ||
                !is_array($notice["actions"]) ||
                !array_is_list($notice["actions"]) ||
                count($notice["actions"]) > 20
            ) {
                throw new \InvalidArgumentException();
            }
            $objections = $decisions = [];
            $void = false;
            foreach ($notice["actions"] as $action) {
                $kind = $action["kind"] ?? "";
                if ($kind === "notice") {
                    throw new \InvalidArgumentException();
                }
                LedgerSchema::keys(
                    $action,
                    array_diff(self::fields($kind), ["notice_id"]),
                );
                self::identity($action["id"], $ids);
                EligibilityRules::date($action["on"]);
                AttendanceCosts::text($action["reference"], 200);
                if (
                    $action["on"] < $notice["sent_on"] ||
                    $action["qualified"] !== true
                ) {
                    throw new \InvalidArgumentException();
                }
                if ($kind === "delivery") {
                    if (
                        !in_array(
                            $action["outcome"],
                            ["delivered", "failed", "unknown"],
                            true,
                        )
                    ) {
                        throw new \InvalidArgumentException();
                    }
                } elseif ($kind === "objection") {
                    $objections[$action["id"]] = $action;
                } elseif ($kind === "consider") {
                    $objection = $objections[$action["objection_id"]] ?? null;
                    $previous = $decisions[$action["objection_id"]] ?? null;
                    if (
                        $objection === null ||
                        $action["on"] < $objection["on"] ||
                        ($previous !== null &&
                            $action["on"] < $previous["on"]) ||
                        !in_array(
                            $action["outcome"],
                            ["warranted", "unwarranted"],
                            true,
                        ) ||
                        $action["information_qualified"] !== true
                    ) {
                        throw new \InvalidArgumentException(
                            trans(
                                "Consider all supplied information for an actual recorded objection.",
                            ),
                        );
                    }
                    $decisions[$action["objection_id"]] = $action;
                } elseif ($kind === "void_notice") {
                    if ($void) {
                        throw new \InvalidArgumentException();
                    }
                    $void = true;
                }
            }
        }
    }

    private static function identity(string $id, array &$ids): void
    {
        new EntityId($id);
        if (isset($ids[$id])) {
            throw new \InvalidArgumentException();
        }
        $ids[$id] = true;
    }

    public static function transition(?array $before, array $after): void
    {
        $old = $before["notices"] ?? [];
        $new = $after["notices"] ?? [];
        self::validate($new);
        if ($before === null) {
            if ($new !== []) {
                throw new \InvalidArgumentException();
            }
            return;
        }
        if (LedgerSchema::hash($old) === LedgerSchema::hash($new)) {
            return;
        }
        if (
            LedgerSchema::hash(self::assessment($before)) !==
                LedgerSchema::hash(self::assessment($after)) ||
            $before["withdrawn"] !== $after["withdrawn"]
        ) {
            throw new \InvalidArgumentException();
        }
        if (
            count($new) === count($old) + 1 &&
            array_slice($new, 0, count($old)) === $old
        ) {
            if ($new[count($old)]["actions"] !== []) {
                throw new \InvalidArgumentException();
            }
            return;
        }
        if (count($new) !== count($old)) {
            throw new \InvalidArgumentException();
        }
        $changed = 0;
        foreach ($old as $i => $notice) {
            if ($notice === $new[$i]) {
                continue;
            }
            ++$changed;
            $actions = $new[$i]["actions"];
            if (
                array_replace($new[$i], ["actions" => $notice["actions"]]) !==
                    $notice ||
                count($actions) !== count($notice["actions"]) + 1 ||
                array_slice($actions, 0, count($notice["actions"])) !==
                    $notice["actions"]
            ) {
                throw new \InvalidArgumentException();
            }
        }
        if ($changed !== 1) {
            throw new \InvalidArgumentException();
        }
    }

    public static function verifyHistory(
        array $history,
        array $definition,
        string $recordedOn,
    ): void {
        $previous =
        $history === []
        ? null
        : $history[count($history) - 1]["definition"];
        $oldCount = count($previous["notices"] ?? []);
        $notices = $definition["notices"] ?? [];
        if (count($notices) > $oldCount) {
            $new = $notices[$oldCount];
            if (
                $new["basis"]["version"] !== count($history) ||
                $previous === null ||
                LedgerSchema::hash(self::assessment($previous)) !==
                    LedgerSchema::hash(self::assessment($definition))
            ) {
                throw new \InvalidArgumentException();
            }
            foreach ($previous['notices'] ?? [] as $prior) {
                $priorBasis = $history[$prior['basis']['version'] - 1]['definition'];
                if (
                    LedgerSchema::hash(self::assessment($priorBasis)) ===
                        LedgerSchema::hash(self::assessment($previous)) &&
                    (!self::voided($prior) || self::warranted($prior))
                ) {
                    throw new \InvalidArgumentException();
                }
            }
        }
        foreach ($definition["notices"] ?? [] as $notice) {
            $basis =
            $history[$notice["basis"]["version"] - 1] ??
            throw new \InvalidArgumentException();
            $d = $basis["definition"];
            if (
                $basis["event_id"] !== $notice["basis"]["event_id"] ||
                LedgerSchema::hash($d) !== $notice["basis"]["source_hash"] ||
                $d["withdrawn"] ||
                $d["result"]["status"] !== "repayment_review" ||
                $notice["amount_minor"] !== $d["result"]["review_minor"] ||
                $notice['amount_minor'] > PellRepaymentEvidence::maximumKnownPrincipal($history, $d) ||
                $notice["sent_on"] < $d["reviewed_on"] ||
                $notice["sent_on"] < $d["action_on"] ||
                $notice["sent_on"] > $recordedOn
            ) {
                throw new \InvalidArgumentException();
            }
            foreach ($notice["actions"] as $action) {
                if ($action["on"] > $recordedOn) {
                    throw new \InvalidArgumentException();
                }
            }
        }
    }

    public static function voided(array $notice): bool
    {
        return in_array(
            "void_notice",
            array_column($notice["actions"], "kind"),
            true,
        );
    }

    private static function warranted(array $notice): bool
    {
        $decisions = [];
        foreach ($notice['actions'] as $action) {
            if ($action['kind'] === 'consider') {
                $decisions[$action['objection_id']] = $action['outcome'];
            }
        }
        return in_array('warranted', $decisions, true);
    }

    public static function summary(array $notices): array
    {
        return array_map(static function (array $notice): array {
            $deliveries = $objections = [];
            foreach ($notice["actions"] as $action) {
                if ($action["kind"] === "delivery") {
                    $deliveries[] = [
                        "on" => $action["on"],
                        "outcome" => $action["outcome"],
                    ];
                } elseif ($action["kind"] === "objection") {
                    $objections[$action["id"]] = [
                        "received_on" => $action["on"],
                        "outcome" => "pending",
                        "considered_on" => null,
                    ];
                } elseif ($action["kind"] === "consider") {
                    $objections[$action["objection_id"]]["outcome"] =
                        $action["outcome"];
                    $objections[$action["objection_id"]]["considered_on"] =
                        $action["on"];
                }
            }
            return [
                "sent_on" => $notice["sent_on"],
                "channel" => $notice["channel"],
                "voided" => self::voided($notice),
                "deliveries" => $deliveries,
                "objections" => array_values($objections),
            ];
        }, $notices);
    }
}
