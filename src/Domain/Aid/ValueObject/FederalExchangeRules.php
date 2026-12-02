<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** Exact file preparation, human custody, actual transfer and individual responses are distinct facts. */
final class FederalExchangeRules
{
    public const int MAX_WIRE_BYTES = 32768;
    public const array PREPARE_FIELDS = [
        "purpose",
        "source_id",
        "enrollment_date",
        "student_eligibility_code",
        "atb_administrator",
        "atb_test",
        "atb_state",
        "atb_completed_on",
        "verification_status",
        "reference",
        "identity_qualified",
        "address_qualified",
        "origination_basis_qualified",
        "new_award_qualified",
        "qualified",
    ];

    private const array POSITION = ['version', 'event_id', 'actor_id', 'on', 'effective_at', 'recorded_at'];

    public static function sourcePosition(string $root, #[\SensitiveParameter] array $fact): array
    {
        return ['id' => $root, 'version' => $fact['version'], 'event_id' => $fact['event_id'],
            'source_hash' => LedgerSchema::hash(array_diff_key($fact, array_flip(self::POSITION)))];
    }

    public static function facts(#[\SensitiveParameter] array $facts, int $year, string $today): void
    {
        if (($facts['purpose'] ?? null) === 'disbursement') {
            PellDisbursementReportRules::facts($facts, $year, $today);
            return;
        }
        LedgerSchema::keys($facts, self::PREPARE_FIELDS);
        if (($facts['purpose'] ?? null) !== 'origination') {
            throw new InvalidArgumentException();
        }
        new EntityId($facts["source_id"]);
        EligibilityRules::date($facts["enrollment_date"]);
        if (
            $year !== 2026 ||
            $facts["enrollment_date"] < "2025-10-01" ||
            $facts["enrollment_date"] > "2027-06-30" ||
            !in_array(
                $facts["verification_status"],
                ["", "V", "S", "W"],
                true,
            ) ||
            !in_array(
                $facts["student_eligibility_code"],
                [
                    "01",
                    "02",
                    "03",
                    "04",
                    "06",
                    "07",
                    "09",
                    "10",
                    "12",
                    "14",
                    "15",
                ],
                true,
            )
        ) {
            throw new InvalidArgumentException(
                trans(
                    "Use the reviewed current COD origination codes and enrollment date range.",
                ),
            );
        }
        $code = $facts["student_eligibility_code"];
        foreach (
            ["atb_administrator", "atb_test", "atb_state", "atb_completed_on"] as $field
        ) {
            $required = false;
            if (in_array($code, ['01', '12'], true)) {
                $required = in_array($field, ['atb_administrator', 'atb_test', 'atb_completed_on'], true);
            } elseif ($code === '03') {
                $required = in_array($field, ['atb_state', 'atb_completed_on'], true);
            }
            if (!$required && $facts[$field] !== null) {
                throw new InvalidArgumentException(
                    trans(
                        "Omit ability-to-benefit details that do not apply to this eligibility code.",
                    ),
                );
            }
            if ($required) {
                if (!is_string($facts[$field]) || trim($facts[$field]) === "") {
                    throw new InvalidArgumentException(
                        trans(
                            "Include the actual required ability-to-benefit details.",
                        ),
                    );
                }
                if ($field === "atb_completed_on") {
                    EligibilityRules::date($facts[$field]);
                    if ($facts[$field] > $today) {
                        throw new InvalidArgumentException();
                    }
                } else {
                    SapRules::text($facts[$field], 10);
                }
            }
        }
        $tests = [
            "01" => ["2002-11-01", "2015-10-31"],
            "02" => ["2002-11-01", "2015-06-30"],
            "03" => ["2002-11-01", null],
            "04" => ["2002-11-01", "2015-10-31"],
            "05" => ["2002-11-01", null],
            "06" => ["2002-11-01", "2007-04-27"],
            "07" => ["2006-05-19", "2015-10-31"],
            "08" => ["1996-10-25", "2023-03-31"],
            "09" => ["2005-03-11", "2015-06-30"],
            "10" => ["2002-11-01", "2004-05-11"],
            "11" => ["2002-11-01", "2015-10-31"],
            "12" => ["2015-07-01", "2023-03-31"],
            "13" => ["2020-06-26", null],
        ];
        $states = [
            "IL" => ["2022-05-16", "2026-05-15"],
            "MN" => ["2022-08-29", "2026-08-31"],
            "MS" => ["2021-04-21", "2024-04-20"],
            "WA" => ["2020-07-01", "2028-08-17"],
            "WI" => ["2020-05-01", "2028-04-20"],
            "IA" => ["2021-03-10", "2024-03-09"],
            "CA" => ["2024-07-31", "2029-07-31"],
        ];
        if (in_array($code, ["01", "12"], true)) {
            if (
                !in_array($facts["atb_administrator"], ["01", "02"], true) ||
                !isset($tests[$facts["atb_test"]])
            ) {
                throw new InvalidArgumentException(
                    trans(
                        "Use a published current COD test and administrator code.",
                    ),
                );
            }
            $window = $tests[$facts["atb_test"]];
        } elseif ($code === "03") {
            $window = $states[$facts['atb_state']] ?? null;
            if ($window === null) {
                throw new InvalidArgumentException(trans('Use a published approved COD state process.'));
            }
        } else {
            $window = null;
        }
        if (
            $window !== null &&
            ($facts["atb_completed_on"] < $window[0] ||
                ($window[1] !== null &&
                    $facts["atb_completed_on"] > $window[1]))
        ) {
            throw new InvalidArgumentException(
                trans(
                    "The completion date falls outside the published COD approval period.",
                ),
            );
        }
        SapRules::text($facts["reference"], 200);
        foreach (
            [
                "identity_qualified",
                "address_qualified",
                "origination_basis_qualified",
                "new_award_qualified",
                "qualified",
            ] as $flag
        ) {
            if ($facts[$flag] !== true) {
                throw new InvalidArgumentException(
                    trans(
                        "Complete every independent federal origination qualification.",
                    ),
                );
            }
        }
    }

    public static function file(array $metadata): void
    {
        LedgerSchema::keys($metadata, [
            "id",
            "protocol",
            "direction",
            "message_class",
            "mailbox",
            "external_id",
            "sha256",
            "bytes",
        ]);
        new EntityId($metadata["id"]);
        if (
            !in_array($metadata['protocol'], ['cod-5.0d', 'cod-5.0e'], true) ||
            !in_array($metadata["direction"], ["outbound", "inbound"], true) ||
            !in_array(
                $metadata["message_class"],
                ["CRPG27IN", "CRPG27OP"],
                true,
            ) ||
            $metadata["mailbox"] !== "TG71900" ||
            !is_string($metadata["external_id"]) ||
            preg_match(
                '/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}\.[0-9]{10}$/D',
                $metadata["external_id"],
            ) !== 1 ||
            !is_string($metadata["sha256"]) ||
            preg_match('/^[a-f0-9]{64}$/D', $metadata["sha256"]) !== 1 ||
            !is_int($metadata["bytes"]) ||
            $metadata["bytes"] < 1 ||
            $metadata["bytes"] > FederalFile::MAX_BYTES
        ) {
            throw new InvalidArgumentException();
        }
        if (
            $metadata["message_class"] !==
            ($metadata["direction"] === "outbound" ? "CRPG27IN" : "CRPG27OP")
        ) {
            throw new InvalidArgumentException();
        }
        $clock = substr($metadata["external_id"], 0, 22);
        $date = \DateTimeImmutable::createFromFormat(
            "!Y-m-d\TH:i:s.u",
            $clock,
            new \DateTimeZone("UTC"),
        );
        if (
            $date === false ||
            (int) $date->format("Y") < 1 ||
            substr($date->format("Y-m-d\TH:i:s.u"), 0, 22) !== $clock ||
            in_array(
                substr($metadata["external_id"], 22),
                ["00000000", "00000001"],
                true,
            )
        ) {
            throw new InvalidArgumentException();
        }
    }

    public static function position(array $p, bool $hash = true): void
    {
        LedgerSchema::keys(
            $p,
            $hash
                ? ["id", "version", "event_id", "source_hash"]
                : ["id", "version", "event_id"],
        );
        new EntityId($p["id"]);
        new EntityId($p["event_id"]);
        if (
            !is_int($p["version"]) ||
            $p["version"] < 1 ||
            $p["version"] > 500 ||
            ($hash &&
                (!is_string($p["source_hash"]) ||
                    preg_match('/^[a-f0-9]{64}$/D', $p["source_hash"]) !== 1))
        ) {
            throw new InvalidArgumentException();
        }
    }

    private static function preparation(#[\SensitiveParameter] array $r): void
    {
        if ($r['facts']['purpose'] === 'disbursement') {
            PellDisbursementReportRules::preparation($r);
            return;
        }
        LedgerSchema::keys($r["basis"], [
            "eligibility",
            "isir",
            "ssn",
            "identity",
            "software",
        ]);
        foreach (["eligibility", "isir"] as $key) {
            self::position($r["basis"][$key]);
        }
        self::position($r["basis"]["ssn"], false);
        if (
            $r["basis"]["eligibility"]["id"] !== $r["facts"]["source_id"] ||
            $r["basis"]["ssn"]["id"] !== $r["person_id"]
        ) {
            throw new InvalidArgumentException();
        }
        $identity = $r["basis"]["identity"];
        LedgerSchema::keys($identity, [
            "person_id",
            "owner_user_id",
            "version",
        ]);
        new EntityId($identity["person_id"]);
        new EntityId($identity["owner_user_id"]);
        if (
            $identity["person_id"] !== $r["person_id"] ||
            !is_int($identity["version"]) ||
            $identity["version"] < 0
        ) {
            throw new InvalidArgumentException();
        }
        LedgerSchema::keys($r["basis"]["software"], ["provider", "version"]);
        SapRules::text($r["basis"]["software"]["provider"], 10);
        SapRules::text($r["basis"]["software"]["version"], 6);
        $p = $r["preview"];
        LedgerSchema::keys($p, [
            "year",
            "financial_award_year",
            "amount_minor",
            "attendance_cost_minor",
            "fps_transaction_number",
            "enrollment_date",
            "student_eligibility_code",
            "verification_status",
            "additional_eligibility",
            "ssn_last_four",
            "currency",
            "no_disbursements",
        ]);
        if (
            $p["year"] !== $r["year"] ||
            $p["financial_award_year"] !== $r["year"] + 1 ||
            !is_int($p["amount_minor"]) ||
            $p["amount_minor"] < 1 ||
            $p["amount_minor"] > 99999999 ||
            !is_int($p["attendance_cost_minor"]) ||
            $p["attendance_cost_minor"] < 1 ||
            $p["attendance_cost_minor"] > 9999999999 ||
            !is_int($p["fps_transaction_number"]) ||
            $p["fps_transaction_number"] < 1 ||
            $p["fps_transaction_number"] > 99 ||
            !is_bool($p["additional_eligibility"]) ||
            !is_string($p["ssn_last_four"]) ||
            preg_match('/^[0-9]{4}$/D', $p["ssn_last_four"]) !== 1 ||
            $p["currency"] !== "USD" ||
            $p["no_disbursements"] !== true
        ) {
            throw new InvalidArgumentException();
        }
        foreach (
            [
                "enrollment_date",
                "student_eligibility_code",
                "verification_status",
            ] as $key
        ) {
            if ($p[$key] !== $r["facts"][$key]) {
                throw new InvalidArgumentException();
            }
        }
    }

    public static function action(#[\SensitiveParameter] array $action): void
    {
        $kind = $action["kind"] ?? null;
        if ($kind === 'reconcile_correction') {
            PellCorrectionReconciliationRules::action($action);
            return;
        }
        if ($kind === 'reconcile_web') {
            PellWebReconciliationRules::action($action);
            return;
        }
        if ($kind === 'web_response') {
            PellWebCheckpointRules::action($action);
            return;
        }
        if ($kind === 'resolve_rejection') {
            PellOriginationRejectionRules::action($action);
            return;
        }
        if ($kind === 'resolve_retry') {
            PellFederalRetryRules::action($action);
            return;
        }
        if ($kind === "prepare") {
            LedgerSchema::keys($action, ["kind", "request"]);
            $r = $action["request"];
            LedgerSchema::keys($r, [
                "student_id",
                "person_id",
                "year",
                "award",
                "institution",
                "basis",
                "preview",
                "facts",
                "file",
                "wire",
                "prepared_on",
            ]);
            new EntityId($r["student_id"]);
            new EntityId($r["person_id"]);
            LedgerSchema::keys($r["award"], [
                "id",
                "version",
                "event_id",
                "source_hash",
            ]);
            new EntityId($r["award"]["id"]);
            new EntityId($r["award"]["event_id"]);
            if (
                !is_int($r["award"]["version"]) ||
                $r["award"]["version"] < 1 ||
                $r["award"]["version"] > 64 ||
                !is_string($r["award"]["source_hash"]) ||
                preg_match('/^[a-f0-9]{64}$/D', $r["award"]["source_hash"]) !==
                    1
            ) {
                throw new InvalidArgumentException();
            }
            PellAwardRules::institution($r["institution"]);
            EligibilityRules::date($r["prepared_on"]);
            self::facts($r["facts"], $r["year"], $r["prepared_on"]);
            self::file($r["file"]);
            if (
                $r["year"] !== $r["institution"]["year"] ||
                $r["file"]["direction"] !== "outbound" ||
                $r["file"]["message_class"] !== "CRPG27IN" ||
                !is_string($r["wire"]) ||
                strlen($r["wire"]) > self::MAX_WIRE_BYTES ||
                strlen($r["wire"]) !== $r["file"]["bytes"] ||
                !hash_equals(
                    $r["file"]["sha256"],
                    hash("sha256", $r["wire"]),
                ) ||
                !is_array($r["basis"]) ||
                !is_array($r["preview"])
            ) {
                throw new InvalidArgumentException();
            }
            self::preparation($r);
            return;
        }
        $fields = match ($kind) {
            "handoff" => ["kind", "qualified"],
            "transfer" => ["kind", "occurred_on", "reference", "qualified"],
            "release" => [
                "kind",
                "reference",
                "not_transmitted_qualified",
                "copies_controlled_qualified",
                "qualified",
            ],
            "response" => [
                "kind",
                "file",
                "result",
                "received_on",
                "reference",
                "source_qualified",
                "qualified",
            ],
            default => throw new InvalidArgumentException(),
        };
        LedgerSchema::keys($action, $fields);
        foreach ($fields as $field) {
            if (
                str_ends_with($field, "qualified") &&
                $action[$field] !== true
            ) {
                throw new InvalidArgumentException(
                    trans(
                        "Qualify the actual custody, transfer or response facts independently.",
                    ),
                );
            }
        }
        if (isset($action["reference"])) {
            SapRules::text($action["reference"], 200);
        }
        foreach (["occurred_on", "received_on"] as $date) {
            if (isset($action[$date])) {
                EligibilityRules::date($action[$date]);
            }
        }
        if ($kind === "response") {
            self::file($action["file"]);
            if (
                $action["file"]["direction"] !== "inbound" ||
                $action["file"]["message_class"] !== "CRPG27OP"
            ) {
                throw new InvalidArgumentException();
            }
            $r = $action["result"];
            LedgerSchema::keys($r, [
                "file_id",
                "status",
                "document_status",
                "document_edits",
                "unmatched_records",
                "records",
                "correction",
            ]);
            new EntityId($r["file_id"]);
            if (
                !in_array(
                    $r["status"],
                    [
                        "received",
                        "document_rejected",
                        "review_required",
                        "matched",
                    ],
                    true,
                ) ||
                !in_array($r["document_status"], ["A", "R", "D", null], true) ||
                !is_int($r["unmatched_records"]) ||
                $r["unmatched_records"] < 0 ||
                !is_array($r["records"]) ||
                !array_is_list($r["records"]) ||
                !in_array(count($r["records"]), [4, 5], true)
            ) {
                throw new InvalidArgumentException();
            }
            if (
                !is_array($r['document_edits']) || !array_is_list($r['document_edits']) ||
                count($r['document_edits']) > 100 ||
                count(array_unique($r['document_edits'], SORT_REGULAR)) !== count($r['document_edits'])
            ) {
                throw new InvalidArgumentException();
            }
            foreach ($r['document_edits'] as $code) {
                if (!is_string($code) || mb_strlen($code, 'UTF-8') > 3) {
                    throw new InvalidArgumentException();
                }
            }
            $positions = [
                "r0" => "reporting_school",
                "r0.a0" => "attended_school",
                "r0.a0.s0" => "student",
                "r0.a0.s0.p0" => "pell_award",
            ];
            if (count($r['records']) === 5) {
                $positions['r0.a0.s0.p0.d0'] = 'pell_disbursement';
            }
            foreach ($r["records"] as $index => $row) {
                LedgerSchema::keys($row, ['position', 'kind', 'code',
                    ...(($row['kind'] ?? null) === 'pell_disbursement' ? ['previous_sequence'] : [])]);
                if (
                    ($row['kind'] ?? null) === 'pell_disbursement' && $row['previous_sequence'] !== null &&
                    (!is_int($row['previous_sequence']) || $row['previous_sequence'] < 1 ||
                        $row['previous_sequence'] > 99)
                ) {
                    throw new InvalidArgumentException();
                }
                if (
                    !in_array($row["code"], ["A", "R", "C", null], true) ||
                    !in_array(
                        $row["position"],
                        array_keys($positions),
                        true,
                    ) ||
                    ($row["position"] !== array_keys($positions)[$index] ||
                        $row["kind"] !== $positions[$row["position"]])
                ) {
                    throw new InvalidArgumentException();
                }
            }
            if ($r['correction'] !== null) {
                PellCorrectedValueRules::descriptor($r['correction']);
                if (count($r['records']) !== 5) {
                    throw new InvalidArgumentException();
                }
            }
            $allAccepted = array_column($r['records'], 'code') === array_fill(0, count($positions), 'A');
            $acceptedOutcome = $allAccepted && $r['unmatched_records'] === 0 && $r['correction'] === null &&
            !in_array('003', $r['document_edits'], true) ? 'matched' : 'review_required';
            $expected = match ($r["document_status"]) {
                null => "received",
                "R" => "document_rejected",
                'A' => $acceptedOutcome,
                default => "review_required",
            };
            if (
                $expected !== $r["status"] ||
                ($r["status"] === "received" &&
                    (array_column($r['records'], 'code') !== array_fill(0, count($positions), null) ||
                        $r["unmatched_records"] !== 0))
            ) {
                throw new InvalidArgumentException();
            }
        }
    }

    public static function apply(
        #[\SensitiveParameter] ?array $before,
        #[\SensitiveParameter] array $action,
        array $position,
    ): array {
        self::action($action);
        $kind = $action["kind"];
        if ($before === null) {
            if (
                $kind !== "prepare" ||
                $position["on"] !== $action["request"]["prepared_on"]
            ) {
                throw new InvalidArgumentException();
            }
            if ($action['request']['facts']['purpose'] === 'disbursement') {
                $a = $action['request']['preview']['disbursement'];
                if (
                    (new \DateTimeImmutable($position['effective_at']))
                    ->setTimezone(new \DateTimeZone($a['timezone']))->format('Y-m-d') !== $a['reviewed_on']
                ) {
                    throw new InvalidArgumentException();
                }
            }
            return [
                "request" => $action["request"],
                "status" => "prepared",
                "handoffs" => [],
                "transfers" => [],
                "responses" => [],
                "release" => null,
                "retry_resolutions" => [],
                "rejection_resolutions" => [],
                "web_responses" => [],
                "web_reconciliations" => [],
                "correction_reconciliations" => [],
            ];
        }
        if (
            $kind === 'prepare' ||
            ($before['release'] !== null &&
                !in_array($kind, ['transfer', 'response', 'resolve_rejection', 'web_response', 'reconcile_web'], true)
            ) ||
            $position['on'] < $before['request']['prepared_on']
        ) {
            throw new InvalidArgumentException();
        }
        if ($kind === 'reconcile_correction') {
            return PellCorrectionReconciliationRules::apply($before, $action, $position);
        }
        if ($kind === 'reconcile_web') {
            return PellWebReconciliationRules::apply($before, $action, $position);
        }
        if ($kind === 'web_response') {
            return PellWebCheckpointRules::observe($before, $action, $position);
        }
        if ($kind === 'resolve_rejection') {
            return PellOriginationRejectionRules::apply($before, $action, $position);
        }
        if ($kind === 'resolve_retry') {
            return PellFederalRetryRules::apply($before, $action, $position);
        }
        $next = $before;
        $fact = $action + $position;
        if ($kind === "handoff") {
            if (count($before["handoffs"]) >= 16) {
                throw new InvalidArgumentException();
            }
            $next["handoffs"][] = $fact;
            if ($before["status"] === "prepared") {
                $next["status"] = "handed_off";
            }
        } elseif ($kind === "transfer") {
            if (
                ($before['handoffs'] === [] && $before['release'] === null) ||
                count($before["transfers"]) >= 8 ||
                $action["occurred_on"] > $position["on"] ||
                $action["occurred_on"] < $before["request"]["prepared_on"]
            ) {
                throw new InvalidArgumentException();
            }
            foreach ($before["transfers"] as $transfer) {
                if ($transfer["reference"] === $action["reference"]) {
                    throw new InvalidArgumentException();
                }
            }
            $next["transfers"][] = $fact;
            if ($before["responses"] === []) {
                $next["status"] = "transferred";
            }
        } elseif ($kind === "release") {
            if ($before["transfers"] !== [] || $before["responses"] !== [] || $before["web_responses"] !== []) {
                throw new InvalidArgumentException(
                    trans(
                        "Reconcile the recorded federal transfer and response before releasing this fence.",
                    ),
                );
            }
            $next["release"] = $fact;
            $next["status"] = "released";
        } else {
            if (
                ($before['handoffs'] === [] && $before['release'] === null) ||
                count($before["responses"]) >= 16 ||
                $action["received_on"] > $position["on"] ||
                $action["received_on"] < $before["request"]["prepared_on"] ||
                $action["file"]["external_id"] !==
                    $before["request"]["file"]["external_id"] ||
                $action['file']['protocol'] !== $before['request']['file']['protocol'] ||
                $action['file']['mailbox'] !== $before['request']['file']['mailbox'] ||
                $action["result"]["file_id"] !==
                    $before["request"]["file"]["id"]
            ) {
                throw new InvalidArgumentException();
            }
            if (
                count($action['result']['records']) !==
                ($before['request']['facts']['purpose'] === 'disbursement' ? 5 : 4)
            ) {
                throw new InvalidArgumentException();
            }
            foreach ($before["responses"] as $response) {
                if ($response["file"]["sha256"] === $action["file"]["sha256"]) {
                    throw new InvalidArgumentException(
                        trans(
                            "This exact COD response has already been retained.",
                        ),
                    );
                }
            }
            $next["responses"][] = $fact;
            $receiptOutcome = $before['responses'] === [] ? 'received' : $before['status'];
            $next["status"] = match ($action["result"]["status"]) {
                'received' => $receiptOutcome,
                "matched" => "accepted",
                default => "review_required",
            };
            if ($before['request']['facts']['purpose'] === 'disbursement') {
                $checkpoint = array_find(
                    $action['result']['records'],
                    static fn(array $row): bool => $row['kind'] === 'pell_disbursement'
                );
                if (
                    $checkpoint['code'] === 'A' && $checkpoint['previous_sequence'] !==
                    $before['request']['preview']['disbursement']['previous_sequence']
                ) {
                    $next['status'] = 'review_required';
                }
            }
            // Contradictory later responses remain an exception; no accepted/rejected outcome is silently replaced.
            $priorOutcomes = array_filter(
                $before["responses"],
                static fn(array $response): bool => $response["result"][
                    "status"
                ] !== "received",
            );
            if (
                $priorOutcomes !== [] &&
                $action["result"]["status"] !== "received"
            ) {
                $next["status"] = "review_required";
            }
        }
        if (
            $before['release'] !== null ||
            in_array(
                $before['status'],
                ['resolved_retry', 'resolved_rejection', 'web_review_required', 'web_reconciled'],
                true
            )
        ) {
            // Actual later evidence can contradict a custody resolution; retain it and reactivate the fence.
            $next['status'] = 'review_required';
        }
        return $next;
    }
}
