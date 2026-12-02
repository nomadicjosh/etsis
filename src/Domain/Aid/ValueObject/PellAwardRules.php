<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Brick\Math\BigRational;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** An institution's actual authorization and reservation. Cash, federal acceptance and corrections stay distinct. */
final class PellAwardRules
{
    public const array INSTITUTION = [
        "year",
        "source_kind",
        "source_routing_id",
        "reporting_routing_id",
        "attended_routing_id",
        "enrollment_school_code",
        "participation_reference",
        "transport",
        "publication",
    ];
    public const array INPUTS = [
        "kind",
        "periods",
        "reference",
        "scope_qualified",
        "funding_qualified",
        "duplicate_qualified",
        "qualified",
    ];

    public static function institution(array $settings, bool $published = true): void
    {
        LedgerSchema::keys($settings, $published ? self::INSTITUTION : array_diff(self::INSTITUTION, ['publication']));
        if ($published) {
            FederalExchangeRules::position($settings['publication']);
            if ($settings['publication']['version'] > 64) {
                throw new InvalidArgumentException();
            }
        }
        if (!is_int($settings["year"])) {
            throw new InvalidArgumentException();
        }
        PellAwardYearCatalog::forYear($settings["year"]);
        foreach (
            [
                "source_routing_id",
                "reporting_routing_id",
                "attended_routing_id",
                "enrollment_school_code",
            ] as $key
        ) {
            if (
                !is_string($settings[$key]) ||
                preg_match('/^[0-9]{8}$/D', $settings[$key]) !== 1 ||
                in_array($settings[$key], ["00000000", "00000001"], true)
            ) {
                throw new InvalidArgumentException(
                    trans(
                        "Use approved institutional COD routing and enrollment identifiers.",
                    ),
                );
            }
        }
        if (
            !in_array(
                $settings["source_kind"],
                ["School", "ThirdPartyServicer"],
                true,
            ) ||
            !is_string($settings["transport"]) ||
            preg_match('/^[a-z][a-z0-9_-]{0,31}$/D', $settings["transport"]) !==
                1
        ) {
            throw new InvalidArgumentException();
        }
        SapRules::text($settings["participation_reference"], 200);
    }

    public static function selections(array $periods): void
    {
        if (
            !array_is_list($periods) ||
            count($periods) < 1 ||
            count($periods) > 6
        ) {
            throw new InvalidArgumentException(
                trans(
                    "Select one to six actual reviewed Pell payment periods.",
                ),
            );
        }
        $seen = [];
        foreach ($periods as $period) {
            if (!is_array($period)) {
                throw new InvalidArgumentException();
            }
            LedgerSchema::keys($period, ["id", "version", "amount_minor"]);
            new EntityId($period["id"]);
            if (
                isset($seen[$period["id"]]) ||
                !is_int($period["version"]) ||
                $period["version"] < 1 ||
                $period["version"] > 64 ||
                !is_int($period["amount_minor"]) ||
                $period["amount_minor"] < 1 ||
                $period["amount_minor"] > 99999999
            ) {
                throw new InvalidArgumentException();
            }
            $seen[$period["id"]] = true;
        }
    }

    public static function source(array $record): array
    {
        $d = $record["definition"];
        EligibilityRules::validate($d);
        foreach (
            array_slice($record["history"], 0, $record["version"]) as $item
        ) {
            self::unpaid($item["definition"]);
        }
        $pell = $d["pell_review"] ?? null;
        $payment = $pell["payment_review"] ?? null;
        if (
            $d["voided"] ||
            $d["outcome"] !== "clear" ||
            ($pell["outcome"] ?? null) !== "clear" ||
            $payment === null ||
            $payment["current_paid_minor"] !== 0 ||
            ($pell["payment_reconciliation"] ?? null) !== null ||
            ($pell["institutional_correction"] ?? null) !== null ||
            ($pell["recalculation"] ?? null) !== null
        ) {
            throw new InvalidArgumentException(
                trans(
                    "Use a current clear unpaid Pell period with a qualified payment ceiling.",
                ),
            );
        }
        $last = $record["history"][$record["version"] - 1];
        return [
            "id" => $record["id"],
            "version" => $record["version"],
            "event_id" => $last["event_id"],
            "source_hash" => LedgerSchema::hash($d),
            "period_id" => $d["period"]["id"],
            "pursuit_id" => $d["pursuit_id"],
            "starts_on" => $d["period"]["starts_on"],
            "ends_on" => $d["period"]["ends_on"],
            "reviewed_on" => $d["reviewed_on"],
            "scheduled_numerator" =>
                $pell["scheduled_review"]["result"]["scheduled_numerator"],
            "scheduled_denominator" =>
                $pell["scheduled_review"]["result"]["scheduled_denominator"],
            "limit" => $payment["result"],
        ];
    }

    public static function unpaid(array $definition): void
    {
        $pell = $definition["pell_review"] ?? null;
        if (
            ($pell["payment_review"]["current_paid_minor"] ?? 0) > 0 ||
            ($pell["payment_reconciliation"]["result"]["gross_minor"] ?? 0) >
                0 ||
            ($pell["institutional_correction"]["result"]["overpayment_minor"] ??
                0) >
                0
        ) {
            throw new InvalidArgumentException(
                trans(
                    "Reconcile the known paid Pell history before changing an unpaid reservation.",
                ),
            );
        }
    }

    public static function total(array $periods): int
    {
        $used = BigRational::of(0);
        $caps = [];
        $total = 0;
        $seen = [];
        foreach ($periods as $i => $period) {
            LedgerSchema::keys($period, ["source", "amount_minor"]);
            $s = $period["source"];
            LedgerSchema::keys($s, [
                "id",
                "version",
                "event_id",
                "source_hash",
                "period_id",
                "pursuit_id",
                "starts_on",
                "ends_on",
                "reviewed_on",
                "scheduled_numerator",
                "scheduled_denominator",
                "limit",
            ]);
            foreach (["id", "event_id", "period_id", "pursuit_id"] as $key) {
                new EntityId($s[$key]);
            }
            foreach (["starts_on", "ends_on", "reviewed_on"] as $key) {
                EligibilityRules::date($s[$key]);
            }
            if (
                $s["starts_on"] >= $s["ends_on"] ||
                isset($seen[$s["period_id"]]) ||
                !is_int($s["version"]) ||
                $s["version"] < 1 ||
                $s["version"] > 64 ||
                !is_string($s["source_hash"]) ||
                preg_match('/^[a-f0-9]{64}$/D', $s["source_hash"]) !== 1
            ) {
                throw new InvalidArgumentException();
            }
            $seen[$s["period_id"]] = true;
            for ($prior = 0; $prior < $i; $prior++) {
                $other = $periods[$prior]["source"];
                if (
                    $s["starts_on"] <= $other["ends_on"] &&
                    $s["ends_on"] >= $other["starts_on"]
                ) {
                    throw new InvalidArgumentException(
                        trans(
                            "Resolve overlapping Pell payment periods before authorizing an award.",
                        ),
                    );
                }
            }
            $amount = $period["amount_minor"];
            $limit = $s["limit"];
            if (
                !is_int($amount) ||
                $amount < 1 ||
                $amount > 99999999 ||
                !is_int($limit["additional_minor"] ?? null) ||
                !in_array($limit["quantum_minor"] ?? null, [1, 100], true) ||
                $amount > $limit["additional_minor"] ||
                $amount % $limit["quantum_minor"] !== 0
            ) {
                throw new InvalidArgumentException(
                    trans(
                        "The authorized amount must fit the exact reviewed unpaid period ceiling.",
                    ),
                );
            }
            $scheduled = BigRational::ofFraction(
                $s["scheduled_numerator"],
                $s["scheduled_denominator"],
            );
            if ($scheduled->compareTo(0) <= 0) {
                throw new InvalidArgumentException();
            }
            $used = $used->plus(
                BigRational::of($amount)->dividedBy($scheduled),
            );
            foreach (["annual", "lifetime", "sequence"] as $kind) {
                $caps[] = BigRational::ofFraction(
                    $limit[$kind . "_remaining_numerator"],
                    $limit[$kind . "_remaining_denominator"],
                )->dividedBy($scheduled);
            }
            $total += $amount;
        }
        foreach ($caps as $cap) {
            if ($used->compareTo($cap) > 0) {
                throw new InvalidArgumentException(
                    trans(
                        "The combined Pell reservations exceed reviewed annual or lifetime eligibility.",
                    ),
                );
            }
        }
        return $total;
    }

    public static function validate(#[\SensitiveParameter] array $d): void
    {
        LedgerSchema::keys($d, [
            "student_id",
            "person_id",
            "year",
            "institution",
            "periods",
            "reference",
            "scope_qualified",
            "funding_qualified",
            "duplicate_qualified",
            "qualified",
            "cancelled",
            "action_on",
            "total_minor",
            "exchange_ids",
            "financial_actions",
            'cash_ids',
            'paid_revision',
            'paid_allocation',
        ]);
        new EntityId($d["student_id"]);
        new EntityId($d["person_id"]);
        self::institution($d["institution"]);
        if (
            $d["year"] !== $d["institution"]["year"] ||
            !is_bool($d["cancelled"])
        ) {
            throw new InvalidArgumentException();
        }
        foreach (
            [
                "scope_qualified",
                "funding_qualified",
                "duplicate_qualified",
                "qualified",
            ] as $key
        ) {
            if ($d[$key] !== true) {
                throw new InvalidArgumentException(
                    trans(
                        "Complete each independent institutional Pell authorization qualification.",
                    ),
                );
            }
        }
        SapRules::text($d["reference"], 200);
        EligibilityRules::date($d["action_on"]);
        if (
            !is_array($d['periods']) || !array_is_list($d["periods"]) ||
            count($d["periods"]) < 1 ||
            count($d["periods"]) > 6 ||
            self::total($d["periods"]) !== $d["total_minor"]
        ) {
            throw new InvalidArgumentException();
        }
        if (
            !is_array($d['exchange_ids']) || !array_is_list($d['exchange_ids']) ||
            count($d['exchange_ids']) > 63 || count(array_unique($d['exchange_ids'])) !== count($d['exchange_ids'])
        ) {
            throw new InvalidArgumentException();
        }
        foreach ($d['exchange_ids'] as $id) {
            new EntityId($id);
        }
        if (
            !is_array($d['cash_ids']) || !array_is_list($d['cash_ids']) || count($d['cash_ids']) > 32 ||
            count(array_unique($d['cash_ids'])) !== count($d['cash_ids'])
        ) {
            throw new InvalidArgumentException();
        }
        foreach ($d['cash_ids'] as $id) {
            new EntityId($id);
        }
        foreach ($d['periods'] as $period) {
            if ($period['source']['reviewed_on'] > $d['action_on']) {
                throw new InvalidArgumentException();
            }
        }
        PellFinancialActions::validate($d);
        if ($d['paid_revision'] !== null) {
            PellPaidRevisionRules::revision($d['paid_revision']);
        }
        if ($d['paid_allocation'] !== null) {
            PellPaidAllocationRules::allocation($d['paid_allocation']);
            if (
                $d['paid_revision'] === null ||
                $d['paid_allocation']['choice']['revision_id'] !== $d['paid_revision']['id']
            ) {
                throw new InvalidArgumentException();
            }
        }
    }

    public static function transition(
        #[\SensitiveParameter] ?array $before,
        #[\SensitiveParameter] array $after,
        string $kind,
    ): void {
        self::validate($after);
        if (
            !in_array($kind, ['authorize', 'cancel', 'link_exchange', 'disburse', 'link_cash', 'revise_paid',
                'allocate_paid'], true) ||
            ($kind === 'cancel') !== $after['cancelled']
        ) {
            throw new InvalidArgumentException();
        }
        if ($kind === 'revise_paid') {
            if ($before === null) {
                throw new InvalidArgumentException();
            }
            PellPaidRevisionRules::transition($before, $after);
            return;
        }
        if ($kind === 'allocate_paid') {
            if ($before === null) {
                throw new InvalidArgumentException();
            }
            PellPaidAllocationRules::transition($before, $after);
            return;
        }
        if ($before === null) {
            if ($after['paid_revision'] !== null || $after['paid_allocation'] !== null) {
                throw new InvalidArgumentException();
            }
            if (
                $after['cancelled'] || $after['exchange_ids'] !== [] || $after['financial_actions'] !== [] ||
                $after['cash_ids'] !== [] ||
                $kind !== 'authorize'
            ) {
                throw new InvalidArgumentException();
            }
        } else {
            if (LedgerSchema::hash($before['paid_allocation']) !== LedgerSchema::hash($after['paid_allocation'])) {
                throw new InvalidArgumentException();
            }
            if (LedgerSchema::hash($before['paid_revision']) !== LedgerSchema::hash($after['paid_revision'])) {
                throw new InvalidArgumentException();
            }
            if ($kind === 'disburse' && $before['paid_revision'] !== null) {
                throw new InvalidArgumentException(trans('Resolve the revised paid award before additional credits.'));
            }
            if ($kind === 'link_cash') {
                if (
                    count($after['cash_ids']) !== count($before['cash_ids']) + 1 ||
                    array_slice($after['cash_ids'], 0, count($before['cash_ids'])) !== $before['cash_ids'] ||
                    array_diff_key($before, ['cash_ids' => true]) !== array_diff_key($after, ['cash_ids' => true]) ||
                    $before['financial_actions'] === []
                ) {
                    throw new InvalidArgumentException();
                }
            } elseif ($before['cash_ids'] !== $after['cash_ids']) {
                throw new InvalidArgumentException();
            }
            if ($kind === 'disburse') {
                $old = $before['financial_actions'];
                $new = $after['financial_actions'];
                if (
                    $before['cancelled'] || count($new) !== count($old) + 1 ||
                    array_slice($new, 0, count($old)) !== $old ||
                    $new[count($new) - 1]['authorization']['award_minor'] !== $before['total_minor'] ||
                    LedgerSchema::hash($new[count($new) - 1]['authorization']['period']) !== LedgerSchema::hash(
                        array_find($before['periods'], static fn(array $p): bool =>
                            $p['source']['id'] === $new[count($new) - 1]['source_id'])
                    ) ||
                    array_diff_key($before, ['financial_actions' => true]) !==
                    array_diff_key($after, ['financial_actions' => true])
                ) {
                    throw new InvalidArgumentException();
                }
            } elseif (
                $before['financial_actions'] !== $after['financial_actions'] ||
                ($before['financial_actions'] !== [] && in_array($kind, ['authorize', 'cancel'], true))
            ) {
                throw new InvalidArgumentException(trans(
                    'Reconcile actual paid Pell before changing its authorization.'
                ));
            }
            if ($kind === 'link_exchange') {
                $old = $before['exchange_ids'];
                $new = $after['exchange_ids'];
                if (
                    $before['cancelled'] || count($new) !== count($old) + 1 ||
                    array_slice($new, 0, count($old)) !== $old ||
                    array_diff_key($before, ['exchange_ids' => true]) !==
                    array_diff_key($after, ['exchange_ids' => true])
                ) {
                    throw new InvalidArgumentException();
                }
            } elseif ($before['exchange_ids'] !== $after['exchange_ids']) {
                throw new InvalidArgumentException();
            }
            if ($after['action_on'] < $before['action_on']) {
                throw new InvalidArgumentException();
            }
            foreach (["student_id", "person_id", "year"] as $key) {
                if ($before[$key] !== $after[$key]) {
                    throw new InvalidArgumentException();
                }
            }
            if (
                $before["institution"]["attended_routing_id"] !==
                    $after["institution"]["attended_routing_id"] ||
                ($after["cancelled"] &&
                    ($before["cancelled"] ||
                        array_diff_key($before, [
                            "cancelled" => true,
                            "action_on" => true,
                        ]) !==
                            array_diff_key($after, [
                                "cancelled" => true,
                                "action_on" => true,
                            ])))
            ) {
                throw new InvalidArgumentException();
            }
        }
    }
}
