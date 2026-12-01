<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Aid\Service\EligibilityLedger;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Explicit institution-wide period inventory, retained in the actual coordinated term decisions. */
final class PellYearReview
{
    public static function child(EntityId $operation, EntityId $case): EntityId
    {
        return DerivedIdentity::from($operation, 'sis.pell_year:' . $case->value);
    }

    public static function position(array $record): array
    {
        $last = $record['history'][$record['version'] - 1];
        return ['id' => $record['id'], 'version' => $record['version'], 'event_id' => $last['event_id'],
            'source_hash' => LedgerSchema::hash($record['definition'])];
    }

    public static function status(array $record): string
    {
        $d = $record['definition'];
        $pell = $d['pell_review'] ?? null;
        if ($d['voided']) {
            return 'excluded_voided';
        }
        if ($pell === null) {
            return 'excluded_no_pell';
        }
        return $record['version'] < 64 && $d['outcome'] === 'clear' && $pell['outcome'] === 'clear' &&
        ($pell['cost_review'] ?? null) !== null && ($pell['scheduled_review'] ?? null) !== null &&
        ($pell['term_review'] ?? null) !== null ? 'included' : 'blocked';
    }

    public static function targets(array $records): array
    {
        $targets = $periods = $roles = [];
        foreach ($records as $record) {
            $status = self::status($record);
            if ($status === 'blocked') {
                throw new \InvalidArgumentException(trans('Resolve every unsupported or incomplete Pell case first.'));
            }
            if ($status !== 'included') {
                continue;
            }
            $d = $record['definition'];
            $role = $d['pursuit_id'] . ':' . $d['pell_review']['term_review']['term_role'];
            if (isset($periods[$d['period']['id']]) || isset($roles[$role])) {
                throw new \InvalidArgumentException(trans('Resolve duplicate Pell payment-period evidence first.'));
            }
            $periods[$d['period']['id']] = $roles[$role] = true;
            $targets[$record['id']] = $d['period'];
        }
        if (count($targets) < 1 || count($targets) > 6) {
            throw new \InvalidArgumentException(trans('Review between one and six supported recorded Pell terms.'));
        }
        $dates = array_values($targets);
        usort($dates, static fn(array $a, array $b): int => strcmp($a['starts_on'], $b['starts_on']));
        $end = '';
        foreach ($dates as $period) {
            if ($period['starts_on'] <= $end) {
                throw new \InvalidArgumentException(trans('Overlapping Pell periods need separate reconciliation.'));
            }
            $end = $period['ends_on'];
        }
        $ids = array_keys($targets);
        sort($ids, SORT_STRING);
        return $ids;
    }

    public static function validate(array $review, array $basis, array $general): void
    {
        LedgerSchema::keys($review, ['operation_id', 'reference', 'complete_qualified', 'inventory', 'case_ids']);
        new EntityId($review['operation_id']);
        AttendanceCosts::text($review['reference'], 200);
        $inventory = $review['inventory'];
        $cases = $review['case_ids'];
        if (
            $review['complete_qualified'] !== true || !is_array($inventory) || !array_is_list($inventory) ||
            count($inventory) < 1 || count($inventory) > 20 || !is_array($cases) || !array_is_list($cases) ||
            count($cases) < 1 || count($cases) > 6
        ) {
            throw new \InvalidArgumentException();
        }
        $positions = [];
        $last = '';
        foreach ($inventory as $position) {
            LedgerSchema::keys($position, ['id', 'version', 'event_id', 'source_hash']);
            new EntityId($position['id']);
            new EntityId($position['event_id']);
            if (
                strcmp($position['id'], $last) <= 0 || !is_int($position['version']) || $position['version'] < 1 ||
                $position['version'] > 64 || !is_string($position['source_hash']) ||
                preg_match('/^[a-f0-9]{64}$/D', $position['source_hash']) !== 1
            ) {
                throw new \InvalidArgumentException();
            }
            $positions[$position['id']] = array_diff_key($position, ['id' => true]);
            $last = $position['id'];
        }
        $last = '';
        foreach ($cases as $id) {
            new EntityId($id);
            if (strcmp($id, $last) <= 0 || !isset($positions[$id])) {
                throw new \InvalidArgumentException();
            }
            $last = $id;
        }
        $id = EligibilityLedger::id(
            new EntityId($general['pursuit_id']),
            $general['year'],
            new EntityId($general['period']['id'])
        )->value;
        if (
            !in_array($id, $cases, true) ||
            LedgerSchema::hash($positions[$id]) !== LedgerSchema::hash($basis)
        ) {
            throw new \InvalidArgumentException();
        }
    }
}
