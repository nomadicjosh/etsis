<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** An attributed local qualification preserves the independent incoming response and genuine money facts. */
final class PellWebReconciliationRules
{
    public const array FLAGS = ['source_qualified', 'inventory_qualified', 'group_qualified',
        'net_qualified', 'sequence_qualified', 'bank_separate_qualified', 'qualified'];
    public const array INPUT = ['kind', 'web_id', 'previous_id', 'credit_ids', 'last_school_sequence',
        'reference', ...self::FLAGS];

    public static function input(#[\SensitiveParameter] array $a): void
    {
        LedgerSchema::keys($a, self::INPUT);
        if (
            $a['kind'] !== 'reconcile_web' || !is_int($a['last_school_sequence']) ||
            $a['last_school_sequence'] < 0 || $a['last_school_sequence'] > 65 ||
            !is_array($a['credit_ids']) || !array_is_list($a['credit_ids']) ||
            $a['credit_ids'] === [] || count($a['credit_ids']) > 63 ||
            count(array_unique($a['credit_ids'], SORT_REGULAR)) !== count($a['credit_ids'])
        ) {
            throw new InvalidArgumentException();
        }
        new EntityId($a['web_id']);
        if ($a['previous_id'] !== null) {
            new EntityId($a['previous_id']);
        }
        foreach ($a['credit_ids'] as $id) {
            new EntityId($id);
        }
        SapRules::text($a['reference'], 200);
        foreach (self::FLAGS as $key) {
            if ($a[$key] !== true) {
                throw new InvalidArgumentException(trans('Independently qualify the actual web checkpoint, complete ' .
                    'federal history and genuine local net credits.'));
            }
        }
    }

    public static function observations(#[\SensitiveParameter] array $s, int $number): array
    {
        $items = [];
        foreach ($s['web_responses'] as $o) {
            if ($o['result']['checkpoint']['number'] === $number) {
                $items[] = ['file_id' => $o['file']['id'],
                    'position' => FederalExchangeRules::sourcePosition($s['request']['file']['id'], $o)];
            }
        }
        return $items;
    }

    public static function covered(#[\SensitiveParameter] array $s, ?int $number = null): bool
    {
        $latest = [];
        $decisions = [...$s['web_reconciliations'], ...array_values(array_filter(
            $s['correction_reconciliations'],
            static fn(array $a): bool => $a['source_kind'] === 'web'
        ))];
        usort($decisions, static fn(array $a, array $b): int => $a['version'] <=> $b['version']);
        foreach ($decisions as $a) {
            $latest[$a['preview']['number']] = $a;
        }
        foreach ($s['web_responses'] as $o) {
            $n = $o['result']['checkpoint']['number'];
            if ($number !== null && $number !== $n) {
                continue;
            }
            $position = FederalExchangeRules::sourcePosition($s['request']['file']['id'], $o);
            $covered = array_find($latest[$n]['basis']['observations'] ?? [], static fn(array $p): bool =>
                $p['file_id'] === $o['file']['id'] &&
                LedgerSchema::hash($p['position']) === LedgerSchema::hash($position));
            if ($covered === null) {
                return false;
            }
        }
        return true;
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
        foreach ($b['peers'] as $p) {
            FederalExchangeRules::position($p);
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
            'period_ends_on', 'timezone', 'gross_minor', 'reduced_minor', 'amount_minor', 'reduction_events']);
        $reductions = PellDisbursementReportRules::reductionEvents($p['reduction_events'], $a['credit_ids']);
        if (
            !is_int($p['number']) || $p['number'] < 1 || $p['number'] > 20 ||
            !is_int($p['sequence']) || $p['sequence'] < 66 || $p['sequence'] > 90 ||
            !is_int($p['previous_sequence']) || $p['previous_sequence'] < 1 || $p['previous_sequence'] > 99 ||
            ($p['previous_sequence'] !== null && $p['previous_sequence'] <= 65 &&
                $a['last_school_sequence'] !== $p['previous_sequence']) ||
            !is_int($p['gross_minor']) || $p['gross_minor'] < 1 || $p['gross_minor'] > 99999999 ||
            !is_int($p['reduced_minor']) || $p['reduced_minor'] < 0 || $p['reduced_minor'] > $p['gross_minor'] ||
            $p['amount_minor'] !== $p['gross_minor'] - $p['reduced_minor'] ||
            array_sum(array_map(array_sum(...), $reductions)) !== $p['reduced_minor']
        ) {
            throw new InvalidArgumentException();
        }
        foreach (['disbursed_on', 'period_starts_on', 'period_ends_on'] as $key) {
            EligibilityRules::date($p[$key]);
        }
        new \DateTimeZone($p['timezone']);
        if ($p['period_starts_on'] >= $p['period_ends_on']) {
            throw new InvalidArgumentException();
        }
    }

    public static function apply(
        #[\SensitiveParameter] array $s,
        #[\SensitiveParameter] array $a,
        array $position
    ): array {
        self::action($a);
        $b = $a['basis'];
        $p = $a['preview'];
        $o = array_find($s['web_responses'], static fn(array $o): bool => $o['file']['id'] === $a['web_id'])
        ?? throw new InvalidArgumentException();
        $c = $o['result']['checkpoint'];
        if (
            $s['request']['facts']['purpose'] !== 'origination' ||
            $b['root']['id'] !== $s['request']['file']['id'] || $b['root']['source_hash'] !== LedgerSchema::hash($s) ||
            $b['root']['version'] !== $position['version'] - 1 ||
            $b['parent']['id'] !== $s['request']['award']['id'] || $o['result']['status'] !== 'accepted' ||
            $c['actual'] !== true || $o['result']['process_on'] === null ||
            $o['result']['process_on'] > (new \DateTimeImmutable($position['on']))->modify('+1 day')->format('Y-m-d') ||
            $p['disbursed_on'] > (new \DateTimeImmutable($position['effective_at']))
                ->setTimezone(new \DateTimeZone($p['timezone']))->format('Y-m-d') ||
            LedgerSchema::hash($b['observation']) !==
                LedgerSchema::hash(FederalExchangeRules::sourcePosition($s['request']['file']['id'], $o)) ||
            LedgerSchema::hash($b['observations']) !== LedgerSchema::hash(self::observations($s, $p['number']))
        ) {
            throw new InvalidArgumentException(trans('Reconcile the genuine current accepted web observation and ' .
                'its original local financial sources.'));
        }
        foreach (
            ['number', 'sequence', 'previous_sequence', 'amount_minor', 'disbursed_on',
            'period_starts_on', 'period_ends_on'] as $key
        ) {
            if ($p[$key] !== $c[$key]) {
                throw new InvalidArgumentException();
            }
        }
        foreach ($s['web_responses'] as $other) {
            $q = $other['result']['checkpoint'];
            if ($q['number'] !== $p['number']) {
                continue;
            }
            $contradictory = false;
            foreach ($q as $key => $value) {
                if ($value !== null && $value !== $c[$key]) {
                    $contradictory = true;
                }
            }
            if (
                ($q['sequence'] !== null && $q['sequence'] > $p['sequence']) ||
                ($other['result']['process_on'] !== null &&
                    $other['result']['process_on'] > $o['result']['process_on']) ||
                ($other['file']['id'] !== $o['file']['id'] && $q['sequence'] === $p['sequence'] &&
                    ($other['result']['status'] !== 'accepted' || $contradictory))
            ) {
                throw new InvalidArgumentException(trans('Resolve the later or contradictory actual web evidence.'));
            }
        }
        $first = array_find($s['web_reconciliations'], static fn(array $r): bool => $r['web_id'] === $a['web_id']);
        if ($first !== null) {
            foreach (['previous_id', 'last_school_sequence', 'preview'] as $key) {
                if (LedgerSchema::hash($first[$key]) !== LedgerSchema::hash($a[$key])) {
                    throw new InvalidArgumentException(
                        trans('Preserve the original qualified web checkpoint mapping.'),
                    );
                }
            }
            $originalCredits = $first['credit_ids'];
            $currentCredits = $a['credit_ids'];
            sort($originalCredits);
            sort($currentCredits);
            if ($originalCredits !== $currentCredits) {
                throw new InvalidArgumentException();
            }
            if (self::covered($s, $p['number'])) {
                throw new InvalidArgumentException(trans('This web checkpoint already has current qualification.'));
            }
        }
        $s['web_reconciliations'][] = $a + $position;
        $s['status'] = self::covered($s) ? 'web_reconciled' : 'web_review_required';
        return $s;
    }
}
