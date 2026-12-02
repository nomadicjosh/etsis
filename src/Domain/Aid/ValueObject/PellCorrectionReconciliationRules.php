<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** Qualified corrected federal values remain C; no school decision creates an upstream A or money movement. */
final class PellCorrectionReconciliationRules
{
    public const array FLAGS = ['source_qualified', 'inventory_qualified', 'correction_qualified',
        'net_qualified', 'eligibility_qualified', 'bank_separate_qualified', 'qualified'];
    public const array INPUT = ['kind', 'source_kind', 'response_id', 'previous_id', 'credit_ids',
        'last_school_sequence', 'reference', ...self::FLAGS];

    public static function input(#[\SensitiveParameter] array $a): void
    {
        LedgerSchema::keys($a, self::INPUT);
        if (
            $a['kind'] !== 'reconcile_correction' || !in_array($a['source_kind'], ['school', 'web'], true) ||
            !is_int($a['last_school_sequence']) || $a['last_school_sequence'] < 0 || $a['last_school_sequence'] > 65 ||
            !is_array($a['credit_ids']) || !array_is_list($a['credit_ids']) || $a['credit_ids'] === [] ||
            count($a['credit_ids']) > 63 ||
            count(array_unique($a['credit_ids'], SORT_REGULAR)) !== count($a['credit_ids'])
        ) {
            throw new InvalidArgumentException();
        }
        new EntityId($a['response_id']);
        if ($a['previous_id'] !== null) {
            new EntityId($a['previous_id']);
        }
        foreach ($a['credit_ids'] as $id) {
            new EntityId($id);
        }
        SapRules::text($a['reference'], 200);
        foreach (self::FLAGS as $flag) {
            if ($a[$flag] !== true) {
                throw new InvalidArgumentException(trans('Qualify the actual corrected values, complete federal ' .
                    'history, current eligibility and genuine local net sources.'));
            }
        }
    }

    public static function observation(#[\SensitiveParameter] array $s, string $id, string $kind): array
    {
        $items = $kind === 'web' ? $s['web_responses'] : $s['responses'];
        return array_find($items, static fn(array $o): bool => $o['file']['id'] === $id)
        ?? throw new InvalidArgumentException();
    }

    public static function observations(#[\SensitiveParameter] array $s, string $kind, int $number): array
    {
        if ($kind === 'web') {
            return PellWebReconciliationRules::observations($s, $number);
        }
        return array_map(static fn(array $o): array => ['file_id' => $o['file']['id'],
            'position' => FederalExchangeRules::sourcePosition($s['request']['file']['id'], $o)], $s['responses']);
    }

    public static function corrected(#[\SensitiveParameter] array $o): array
    {
        $r = $o['result'];
        if (
            $r['document_status'] !== 'A' || in_array('003', $r['document_edits'], true) ||
            ($r['unmatched_records'] ?? 0) !== 0 ||
            array_column($r['records'], 'kind') !==
                ['reporting_school', 'attended_school', 'student', 'pell_award', 'pell_disbursement'] ||
            array_column($r['records'], 'code') !== ['A', 'A', 'A', 'A', 'C'] ||
            $r['correction'] === null || $r['correction']['status'] !== 'complete'
        ) {
            throw new InvalidArgumentException(trans('Select a complete actual corrected Pell disbursement with ' .
                'accepted ancestors and explicit corrected values.'));
        }
        PellCorrectedValueRules::descriptor($r['correction']);
        return $r['correction'];
    }

    public static function current(#[\SensitiveParameter] array $s, ?string $sourceId = null): bool
    {
        $latest = array_find(array_reverse($s['correction_reconciliations']), static fn(array $a): bool =>
            $sourceId === null || $a['response_id'] === $sourceId);
        if ($latest === null) {
            return false;
        }
        try {
            $o = self::observation($s, $latest['response_id'], $latest['source_kind']);
            self::corrected($o);
            return LedgerSchema::hash(self::observations($s, $latest['source_kind'], $latest['preview']['number'])) ===
            LedgerSchema::hash($latest['basis']['observations']);
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    public static function action(#[\SensitiveParameter] array $a): void
    {
        LedgerSchema::keys($a, [...self::INPUT, 'basis', 'preview']);
        self::input(array_diff_key($a, ['basis' => true, 'preview' => true]));
        $b = $a['basis'];
        LedgerSchema::keys($b, ['parent', 'root', 'observation', 'peers', 'financial_hash', 'observations']);
        foreach (['parent', 'root', 'observation'] as $key) {
            FederalExchangeRules::position($b[$key]);
        }
        if (
            !is_array($b['peers']) || !array_is_list($b['peers']) || count($b['peers']) > 63 ||
            !is_array($b['observations']) || !array_is_list($b['observations']) ||
            $b['observations'] === [] || count($b['observations']) > 63 ||
            !is_string($b['financial_hash']) || preg_match('/^[a-f0-9]{64}$/D', $b['financial_hash']) !== 1
        ) {
            throw new InvalidArgumentException();
        }
        foreach ($b['peers'] as $position) {
            FederalExchangeRules::position($position);
        }
        $seen = [];
        foreach ($b['observations'] as $o) {
            LedgerSchema::keys($o, ['file_id', 'position']);
            new EntityId($o['file_id']);
            FederalExchangeRules::position($o['position']);
            if (isset($seen[$o['file_id']])) {
                throw new InvalidArgumentException();
            }
            $seen[$o['file_id']] = true;
        }
        $p = $a['preview'];
        LedgerSchema::keys($p, ['number', 'sequence', 'previous_sequence', 'disbursed_on', 'period_starts_on',
            'period_ends_on', 'timezone', 'gross_minor', 'reduced_minor', 'amount_minor',
            'reduction_events', 'reporting']);
        $reduced = PellDisbursementReportRules::reductionEvents($p['reduction_events'], $a['credit_ids']);
        if (
            !is_int($p['number']) || $p['number'] < 1 || $p['number'] > 20 || !is_int($p['sequence']) ||
            ($a['source_kind'] === 'school' && ($p['sequence'] < 1 || $p['sequence'] > 65 ||
                $a['last_school_sequence'] !== $p['sequence'])) ||
            ($a['source_kind'] === 'web' && ($p['sequence'] < 66 || $p['sequence'] > 90 ||
                !is_int($p['previous_sequence']))) ||
            ($p['previous_sequence'] !== null && (!is_int($p['previous_sequence']) ||
                $p['previous_sequence'] < 1 || $p['previous_sequence'] > 99)) ||
            !is_int($p['gross_minor']) || $p['gross_minor'] < 1 || $p['gross_minor'] > 99999999 ||
            !is_int($p['reduced_minor']) || $p['reduced_minor'] < 0 ||
            $p['amount_minor'] !== $p['gross_minor'] - $p['reduced_minor'] || $p['amount_minor'] < 0 ||
            array_sum(array_map(array_sum(...), $reduced)) !== $p['reduced_minor']
        ) {
            throw new InvalidArgumentException();
        }
        foreach (['disbursed_on', 'period_starts_on', 'period_ends_on'] as $key) {
            EligibilityRules::date($p[$key]);
        }
        new \DateTimeZone($p['timezone']);
        LedgerSchema::keys($p['reporting'], ['enrollment_school_code', 'enrollment_status', 'enrollment_intensity',
            'program']);
        foreach (['enrollment_school_code', 'enrollment_status', 'enrollment_intensity'] as $key) {
            PellCorrectedValueRules::value($key, $p['reporting'][$key]);
        }
        PellDisbursementReportRules::program($p['reporting']['program']);
    }

    public static function apply(
        #[\SensitiveParameter] array $s,
        #[\SensitiveParameter] array $a,
        array $position
    ): array {
        self::action($a);
        $o = self::observation($s, $a['response_id'], $a['source_kind']);
        $d = self::corrected($o);
        $p = $a['preview'];
        $b = $a['basis'];
        if (
            $b['root']['id'] !== $s['request']['file']['id'] ||
            $b['root']['source_hash'] !== LedgerSchema::hash($s) ||
            $b['root']['version'] !== $position['version'] - 1 ||
            $b['parent']['id'] !== $s['request']['award']['id'] || $d['values']['actual'] !== true ||
            $d['process_on'] > (new \DateTimeImmutable($position['on']))->modify('+1 day')->format('Y-m-d') ||
            $p['disbursed_on'] > (new \DateTimeImmutable($position['effective_at']))
                ->setTimezone(new \DateTimeZone($p['timezone']))->format('Y-m-d') ||
            LedgerSchema::hash($b['observation']) !==
                LedgerSchema::hash(FederalExchangeRules::sourcePosition($s['request']['file']['id'], $o)) ||
            LedgerSchema::hash($b['observations']) !==
                LedgerSchema::hash(self::observations($s, $a['source_kind'], $p['number']))
        ) {
            throw new InvalidArgumentException();
        }
        foreach (
            ['number', 'sequence', 'previous_sequence', 'disbursed_on', 'period_starts_on', 'period_ends_on',
            'amount_minor', 'reporting'] as $key
        ) {
            if (LedgerSchema::hash($p[$key]) !== LedgerSchema::hash($d['values'][$key])) {
                throw new InvalidArgumentException(trans('Use the actual corrected values and genuine original ' .
                    'financial sources.'));
            }
        }
        if ($a['source_kind'] === 'school') {
            $r = $s['request'];
            if (
                $r['facts']['purpose'] !== 'disbursement' || $s['release'] !== null ||
                $a['credit_ids'] !== $r['facts']['credit_ids'] || $a['previous_id'] !== $r['facts']['previous_id'] ||
                $p['number'] !== $r['facts']['number'] ||
                $p['sequence'] !== $r['preview']['disbursement']['sequence'] ||
                $p['previous_sequence'] !== $r['preview']['disbursement']['previous_sequence']
            ) {
                throw new InvalidArgumentException();
            }
            foreach ($s['responses'] as $other) {
                if ($other['result']['status'] === 'received') {
                    continue;
                }
                $otherCorrection = self::corrected($other);
                unset($otherCorrection['process_on']);
                $expected = $d;
                unset($expected['process_on']);
                if (LedgerSchema::hash($otherCorrection) !== LedgerSchema::hash($expected)) {
                    throw new InvalidArgumentException(
                        trans('Reconcile the contradictory actual corrected responses.')
                    );
                }
            }
        } else {
            if (
                $s['request']['facts']['purpose'] !== 'origination' ||
                ($p['previous_sequence'] <= 65 && $a['last_school_sequence'] !== $p['previous_sequence'])
            ) {
                throw new InvalidArgumentException();
            }
            foreach ($s['web_responses'] as $other) {
                $v = $other['result']['correction']['values'] ?? $other['result']['checkpoint'];
                if ($v['number'] !== $p['number']) {
                    continue;
                }
                if (
                    $v['sequence'] === $p['sequence'] && $other['file']['id'] !== $o['file']['id'] &&
                    $other['result']['status'] !== 'accepted'
                ) {
                    self::corrected($other);
                    if (LedgerSchema::hash($v['reporting']) !== LedgerSchema::hash($p['reporting'])) {
                        throw new InvalidArgumentException();
                    }
                }
                if (
                    ($v['sequence'] !== null && $v['sequence'] > $p['sequence']) ||
                    ($other['result']['process_on'] !== null && $other['result']['process_on'] > $d['process_on']) ||
                    ($other['file']['id'] !== $o['file']['id'] && $v['sequence'] === $p['sequence'] &&
                        (array_column($other['result']['records'], 'code') !== ['A', 'A', 'A', 'A', 'A'] &&
                            ($other['result']['correction']['status'] ?? null) !== 'complete'))
                ) {
                    throw new InvalidArgumentException(
                        trans('Resolve the later or contradictory web correction first.')
                    );
                }
                if ($v['sequence'] === $p['sequence']) {
                    foreach (
                        ['amount_minor', 'disbursed_on', 'actual', 'period_starts_on', 'period_ends_on',
                        'previous_sequence'] as $key
                    ) {
                        $expected = $key === 'actual' ? true : $p[$key];
                        if ($v[$key] !== null && $v[$key] !== $expected) {
                            throw new InvalidArgumentException();
                        }
                    }
                }
            }
        }
        $first = array_find($s['correction_reconciliations'], static fn(array $r): bool =>
            $r['response_id'] === $a['response_id']);
        if ($first !== null) {
            foreach (['source_kind', 'previous_id', 'credit_ids', 'last_school_sequence', 'preview'] as $key) {
                if (LedgerSchema::hash($first[$key]) !== LedgerSchema::hash($a[$key])) {
                    throw new InvalidArgumentException(trans('Preserve the original qualified correction mapping.'));
                }
            }
            if (self::current($s, $a['response_id'])) {
                throw new InvalidArgumentException(trans('This correction already has current qualification.'));
            }
        }
        $s['correction_reconciliations'][] = $a + $position;
        $s['status'] = $a['source_kind'] === 'school' ? 'corrected_reconciled'
        : (PellWebReconciliationRules::covered($s) ? 'web_reconciled' : 'web_review_required');
        return $s;
    }
}
