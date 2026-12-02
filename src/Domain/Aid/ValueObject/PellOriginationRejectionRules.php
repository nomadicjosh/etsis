<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** A rejected unpaid origination can be closed without turning its response into an acceptance. */
final class PellOriginationRejectionRules
{
    public const array FLAGS = ['source_qualified', 'inventory_qualified', 'unpaid_qualified',
        'copies_controlled_qualified', 'qualified'];
    public const array INPUT = ['kind', 'reference', ...self::FLAGS];

    public static function input(#[\SensitiveParameter] array $a): void
    {
        LedgerSchema::keys($a, self::INPUT);
        if ($a['kind'] !== 'resolve_rejection') {
            throw new InvalidArgumentException();
        }
        SapRules::text($a['reference'], 200);
        foreach (self::FLAGS as $flag) {
            if ($a[$flag] !== true) {
                throw new InvalidArgumentException(trans('Qualify the actual rejection, unpaid position and complete ' .
                    'federal inventory before resolving this origination.'));
            }
        }
    }

    public static function rejection(#[\SensitiveParameter] array $s): string
    {
        if ($s['request']['facts']['purpose'] !== 'origination' || $s['web_responses'] !== []) {
            throw new InvalidArgumentException();
        }
        $results = array_column(array_values(array_filter($s['responses'], static fn(array $r): bool =>
            $r['result']['status'] !== 'received')), 'result');
        if ($results === [] || count(array_unique(array_map(LedgerSchema::hash(...), $results))) !== 1) {
            throw new InvalidArgumentException(trans('Reconcile the missing or contradictory federal outcomes first.'));
        }
        $r = $results[0];
        if (
            $r['unmatched_records'] !== 0 || !in_array($r['document_status'], ['A', 'R'], true) ||
            count($r['records']) !== 4
        ) {
            throw new InvalidArgumentException();
        }
        if (
            in_array('003', $r['document_edits'], true) || array_any(
                $r['document_edits'],
                static fn(string $code): bool => preg_match('/^[0-9]{3}$/D', $code) !== 1
            )
        ) {
            throw new InvalidArgumentException(trans('Reconcile the duplicate or unknown document edit first.'));
        }
        $codes = array_column($r['records'], 'code');
        if ($r['document_status'] === 'R') {
            if (array_diff($codes, [null, 'R']) !== []) {
                throw new InvalidArgumentException();
            }
            return 'document';
        }
        $rejected = array_search('R', $codes, true);
        if (
            $rejected === false || array_slice($codes, 0, $rejected) !== array_fill(0, $rejected, 'A') ||
            array_diff(array_slice($codes, $rejected), [null, 'R']) !== []
        ) {
            throw new InvalidArgumentException(trans('Resolve only a genuine rejected origination without accepted ' .
                'or corrected descendant records.'));
        }
        return $r['records'][$rejected]['kind'];
    }

    public static function action(#[\SensitiveParameter] array $a): void
    {
        LedgerSchema::keys($a, [...self::INPUT, 'basis', 'preview']);
        self::input(array_diff_key($a, ['basis' => true, 'preview' => true]));
        LedgerSchema::keys($a['basis'], ['parent', 'rejected', 'peers', 'responses_hash', 'unpaid']);
        foreach (['parent', 'rejected'] as $key) {
            FederalExchangeRules::position($a['basis'][$key]);
        }
        foreach (['peers' => 63, 'unpaid' => 6] as $key => $maximum) {
            $positions = $a['basis'][$key];
            if (
                !is_array($positions) || !array_is_list($positions) || count($positions) > $maximum ||
                ($key === 'unpaid' && $positions === [])
            ) {
                throw new InvalidArgumentException();
            }
            foreach ($positions as $source) {
                FederalExchangeRules::position($source);
            }
            if (count(array_unique(array_column($positions, 'id'))) !== count($positions)) {
                throw new InvalidArgumentException();
            }
        }
        if (
            !is_string($a['basis']['responses_hash']) ||
            preg_match('/^[a-f0-9]{64}$/D', $a['basis']['responses_hash']) !== 1
        ) {
            throw new InvalidArgumentException();
        }
        LedgerSchema::keys($a['preview'], ['level']);
        if (
            !in_array($a['preview']['level'], ['document', 'reporting_school', 'attended_school', 'student',
            'pell_award'], true)
        ) {
            throw new InvalidArgumentException();
        }
    }

    public static function apply(
        #[\SensitiveParameter] array $s,
        #[\SensitiveParameter] array $a,
        array $position
    ): array {
        self::action($a);
        if (
            !in_array($s['status'], ['review_required', 'resolved_rejection'], true) ||
            $a['basis']['parent']['id'] !== $s['request']['award']['id'] ||
            $a['basis']['rejected']['id'] !== $s['request']['file']['id'] ||
            $a['basis']['rejected']['version'] !== $position['version'] - 1 ||
            $a['basis']['rejected']['source_hash'] !== LedgerSchema::hash($s) ||
            $a['basis']['responses_hash'] !== LedgerSchema::hash($s['responses']) ||
            $a['preview']['level'] !== self::rejection($s)
        ) {
            throw new InvalidArgumentException();
        }
        $s['rejection_resolutions'][] = $a + $position;
        $s['status'] = 'resolved_rejection';
        return $s;
    }

    public static function current(#[\SensitiveParameter] array $s): bool
    {
        if ($s['status'] !== 'resolved_rejection' || $s['rejection_resolutions'] === []) {
            return false;
        }
        $last = $s['rejection_resolutions'][count($s['rejection_resolutions']) - 1];
        try {
            return $last['basis']['responses_hash'] === LedgerSchema::hash($s['responses']) &&
            $last['preview']['level'] === self::rejection($s);
        } catch (InvalidArgumentException) {
            return false;
        }
    }
}
