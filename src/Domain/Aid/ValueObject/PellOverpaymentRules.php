<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Complete initial student-data-correction assessments and preserved external procedure evidence. */
final class PellOverpaymentRules
{
    public const array INPUTS = [
        "complete_qualified",
        "initial_qualified",
        "responsibility_qualified",
        "qualified",
        "reference",
    ];

    public static function catalog(int $year): array
    {
        if ($year !== 2026) {
            throw new \InvalidArgumentException(
                trans("No reviewed student Pell overpayment rules exist for this year."),
            );
        }
        return [
            "year" => $year,
            "edition" => "fsa-2026-2027-pell-student-assessment-2026-12-01",
            "reviewed_on" => "2026-12-01",
            "method" => "initial_student_data_correction_zero_award",
            "small_original_minor" => 2500,
            "reference" => "https://www.ecfr.gov/current/title-34/section-690.79",
        ];
    }

    public static function sources(array $records, string $today): array
    {
        $members = $inventory = [];
        foreach ($records as $record) {
            if (PellYearReview::status($record) !== "included") {
                throw new \InvalidArgumentException(
                    trans(
                        "Mixed or excluded period evidence requires separate handling " .
                        "before a complete initial assessment.",
                    ),
                );
            }
            $inventory[] = PellYearReview::position($record);
        }
        $ids = PellYearReview::targets($records);
        $manifest = null;
        foreach ($ids as $id) {
            $record = $records[$id];
            $d = $record["definition"];
            PellPaymentReconciliation::scope($d);
            $p = $d["pell_review"]["payment_reconciliation"] ?? null;
            $yearReview = $d["pell_review"]["recalculation"]["year_review"] ?? null;
            $manifest ??= $yearReview;
            if (
                ($d["pell_review"]["institutional_correction"] ?? null) !== null ||
                $p === null ||
                $p["reviewed_on"] !== $today ||
                $p["pending"] ||
                $yearReview === null ||
                $yearReview["case_ids"] !== $ids ||
                LedgerSchema::hash($yearReview) !== LedgerSchema::hash($manifest)
            ) {
                throw new \InvalidArgumentException(
                    trans(
                        "Review complete current payment evidence for every period " .
                        "and resolve conflicting school responsibility.",
                    ),
                );
            }
            $observations = [];
            foreach ($p["entries"] as $entry) {
                if (!$entry["voided"]) {
                    $observations[] = array_intersect_key(
                        $entry,
                        array_flip(["id", "kind", "parent_id", "amount_minor", "source_reference"]),
                    );
                }
            }
            $members[] = PellYearReview::position($record) + [
                "program" => $d["program"],
                "period" => $d["period"],
                "observations" => $observations,
            ];
        }
        return [
            "reviewed_on" => $today,
            "inventory" => $inventory,
            "case_ids" => $ids,
            "members" => $members,
        ];
    }

    public static function calculate(array $sources, array $rules): array
    {
        LedgerSchema::keys($sources, ["reviewed_on", "inventory", "case_ids", "members"]);
        EligibilityRules::date($sources["reviewed_on"]);
        if (
            !is_array($sources["inventory"]) ||
            !array_is_list($sources["inventory"]) ||
            count($sources["inventory"]) < 1 ||
            count($sources["inventory"]) > 20 ||
            !is_array($sources["members"]) ||
            !array_is_list($sources["members"]) ||
            count($sources["members"]) < 1 ||
            count($sources["members"]) > 6 ||
            count($sources["members"]) !== count($sources["inventory"]) ||
            array_column($sources["members"], "id") !== $sources["case_ids"] ||
            count(array_unique($sources["case_ids"])) !== count($sources["case_ids"])
        ) {
            throw new \InvalidArgumentException();
        }
        $positions = [];
        foreach ($sources["inventory"] as $position) {
            LedgerSchema::keys($position, ["id", "version", "event_id", "source_hash"]);
            new EntityId($position["id"]);
            new EntityId($position["event_id"]);
            if (
                isset($positions[$position["id"]]) ||
                !is_int($position["version"]) ||
                $position["version"] < 1 ||
                $position["version"] > 64 ||
                !is_string($position["source_hash"]) ||
                preg_match('/^[a-f0-9]{64}$/D', $position["source_hash"]) !== 1
            ) {
                throw new \InvalidArgumentException();
            }
            $positions[$position["id"]] = $position;
        }
        $identities = $ids = [];
        $gross = $returns = 0;
        foreach ($sources["members"] as $member) {
            LedgerSchema::keys($member, [
                "id",
                "version",
                "event_id",
                "source_hash",
                "program",
                "period",
                "observations",
            ]);
            LedgerSchema::keys($member["program"], ["id", "code", "title"]);
            LedgerSchema::keys($member["period"], ["id", "code", "starts_on", "ends_on"]);
            new EntityId($member["program"]["id"]);
            new EntityId($member["period"]["id"]);
            AttendanceCosts::text($member["program"]["code"], 100);
            AttendanceCosts::text($member["program"]["title"], 500);
            AttendanceCosts::text($member["period"]["code"], 100);
            EligibilityRules::date($member["period"]["starts_on"]);
            EligibilityRules::date($member["period"]["ends_on"]);
            $position = array_diff_key($member, [
                "observations" => true,
                "program" => true,
                "period" => true,
            ]);
            if (
                LedgerSchema::hash($position) !== LedgerSchema::hash($positions[$member["id"]] ?? null) ||
                !is_array($member["observations"]) ||
                !array_is_list($member["observations"]) ||
                count($member["observations"]) > 20
            ) {
                throw new \InvalidArgumentException();
            }
            $payments = $allocations = $returned = [];
            foreach ($member["observations"] as $entry) {
                LedgerSchema::keys($entry, ["id", "kind", "parent_id", "amount_minor", "source_reference"]);
                new EntityId($entry["id"]);
                AttendanceCosts::text($entry["source_reference"], 200);
                $identity = $entry["kind"] . ":" . trim($entry["source_reference"]);
                if (
                    isset($identities[$identity]) ||
                    isset($ids[$entry["id"]]) ||
                    !in_array($entry["kind"], ["payment", "return"], true) ||
                    !is_int($entry["amount_minor"]) ||
                    $entry["amount_minor"] < 1 ||
                    $entry["amount_minor"] > 99999999
                ) {
                    throw new \InvalidArgumentException(
                        trans("Resolve duplicate or invalid payment evidence across all periods."),
                    );
                }
                $identities[$identity] = $ids[$entry["id"]] = true;
                if ($entry["kind"] === "payment") {
                    if ($entry["parent_id"] !== null) {
                        throw new \InvalidArgumentException();
                    }
                    $payments[$entry["id"]] = $entry["amount_minor"];
                    $gross += $entry["amount_minor"];
                } else {
                    if (!is_string($entry["parent_id"])) {
                        throw new \InvalidArgumentException();
                    }
                    new EntityId($entry["parent_id"]);
                    $returned[] = $entry;
                }
            }
            foreach ($returned as $entry) {
                $parent = $entry["parent_id"];
                $allocations[$parent] = ($allocations[$parent] ?? 0) + $entry["amount_minor"];
                if (!isset($payments[$parent]) || $allocations[$parent] > $payments[$parent]) {
                    throw new \InvalidArgumentException();
                }
                $returns += $entry["amount_minor"];
            }
        }
        if ($gross === 0) {
            throw new \InvalidArgumentException(
                trans("An assessment requires an actual original overpayment."),
            );
        }
        $net = $gross - $returns;
        $small = $gross < $rules["small_original_minor"];
        return [
            "original_minor" => $gross,
            "returned_minor" => $returns,
            "remaining_minor" => $net,
            "review_minor" => $small ? 0 : $net,
            "currency" => "USD",
            "status" => $net === 0 ? "no_balance" : ($small ? "small_original" : "repayment_review"),
        ];
    }

    public static function validate(array $d): void
    {
        LedgerSchema::keys($d, [
            "student_id",
            "person_id",
            "year",
            "reviewed_on",
            "action_on",
            "withdrawn",
            "sources",
            "rules",
            "result",
            ...self::INPUTS,
            ...(array_key_exists('notices', $d) ? ['notices'] : []),
            ...(array_key_exists('repayments', $d) ? ['repayments'] : []),
        ]);
        PellOverpaymentNotices::validate($d['notices'] ?? []);
        PellRepaymentEvidence::state($d['repayments'] ?? []);
        new EntityId($d["student_id"]);
        new EntityId($d["person_id"]);
        EligibilityRules::date($d["reviewed_on"]);
        EligibilityRules::date($d["action_on"]);
        AttendanceCosts::text($d["reference"], 200);
        LedgerSchema::keys($d["rules"], [
            "year",
            "edition",
            "reviewed_on",
            "method",
            "small_original_minor",
            "reference",
        ]);
        $rules = $d["rules"];
        EligibilityRules::date($rules["reviewed_on"]);
        AttendanceCosts::text($rules["edition"], 100);
        AttendanceCosts::text($rules["reference"], 300);
        foreach (array_diff(self::INPUTS, ["reference"]) as $flag) {
            if ($d[$flag] !== true) {
                throw new \InvalidArgumentException(
                    trans("Explicitly qualify complete initial evidence and actual student responsibility."),
                );
            }
        }
        if (
            !is_int($d["year"]) ||
            $d["year"] !== $rules["year"] ||
            $rules["method"] !== "initial_student_data_correction_zero_award" ||
            $rules["small_original_minor"] !== 2500 ||
            $rules["reviewed_on"] > $d["reviewed_on"] ||
            $d["sources"]["reviewed_on"] !== $d["reviewed_on"] ||
            $d["action_on"] < $d["reviewed_on"] ||
            !is_bool($d["withdrawn"]) ||
            LedgerSchema::hash($d["result"]) !== LedgerSchema::hash(self::calculate($d["sources"], $rules))
        ) {
            throw new \InvalidArgumentException();
        }
    }

    public static function transition(?array $before, array $after): void
    {
        self::validate($after);
        PellOverpaymentNotices::transition($before, $after);
        PellRepaymentEvidence::transition($before, $after);
        if ($before === null) {
            if ($after["withdrawn"]) {
                throw new \InvalidArgumentException();
            }
            return;
        }
        foreach (["student_id", "person_id", "year"] as $field) {
            if ($before[$field] !== $after[$field]) {
                throw new \InvalidArgumentException();
            }
        }
        if (
            $after["action_on"] < $before["action_on"] ||
            ($after["withdrawn"] &&
                LedgerSchema::hash($after) !== LedgerSchema::hash(array_replace($before, [
                    'withdrawn' => true, 'action_on' => $after['action_on'],
                    ...($before['withdrawn'] ? array_intersect_key($after, array_flip(['notices', 'repayments'])) : []),
                ]))) ||
            ($after['withdrawn'] && $before['withdrawn'] &&
                LedgerSchema::hash([$before['notices'] ?? [], $before['repayments'] ?? []]) ===
                    LedgerSchema::hash([$after['notices'] ?? [], $after['repayments'] ?? []]))
        ) {
            throw new \InvalidArgumentException();
        }
    }
}
