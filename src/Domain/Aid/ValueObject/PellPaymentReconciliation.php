<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Dated review of completed external evidence, without a monetary posting or federal-closeout decision. */
final class PellPaymentReconciliation
{
    public const array INPUTS = ['entries', 'pending', 'pending_reference', 'reference', 'qualified'];
    public const array ENTRY = ['id', 'kind', 'parent_id', 'occurred_on', 'amount_minor', 'source_reference',
        'evidence_reference', 'cod_reference', 'voided', 'void_reason', 'replaces_id'];

    public static function catalog(int $year): array
    {
        if ($year !== 2026) {
            throw new \InvalidArgumentException(trans(
                'No reviewed Pell payment-reconciliation rules exist for this year.'
            ));
        }
        return ['year' => 2026, 'edition' => 'fsa-2026-2027-pell-payment-evidence-2026-12-01',
            'reviewed_on' => '2026-12-01', 'method' => 'zero_award_external_evidence',
            'reference' => 'https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol4/' .
                'ch5-reconciliation-pell-grant-and-campus-based-programs'];
    }

    public static function scope(array $d): void
    {
        $pell = $d['pell_review'] ?? null;
        if (
            $d['voided'] || $d['outcome'] !== 'clear' || ($pell['outcome'] ?? null) !== 'clear' ||
            ($pell['recalculation']['annual_outcome']['result']['status'] ?? null) !== 'no_award' ||
            ($pell['scheduled_review']['result']['scheduled_numerator'] ?? null) !== '0' ||
            ($pell['term_review']['result']['term_numerator'] ?? null) !== '0'
        ) {
            throw new \InvalidArgumentException(trans(
                'Choose a genuine current financial no-award term to reconcile.'
            ));
        }
    }

    public static function calculate(array $fact, array $d): array
    {
        $rules = $fact['rules'];
        LedgerSchema::keys($rules, ['year', 'edition', 'reviewed_on', 'method', 'reference']);
        EligibilityRules::date($rules['reviewed_on']);
        AttendanceCosts::text($rules['edition'], 100);
        AttendanceCosts::text($rules['reference'], 300);
        AttendanceCosts::text($fact['reference'], 200);
        EligibilityRules::date($fact['reviewed_on']);
        if (
            $rules['year'] !== $d['year'] || $rules['method'] !== 'zero_award_external_evidence' ||
            $rules['reviewed_on'] > $fact['reviewed_on'] || $fact['qualified'] !== true ||
            !is_bool($fact['pending']) || !is_array($fact['entries']) || !array_is_list($fact['entries']) ||
            count($fact['entries']) > 20 || ($fact['pending'] ? $fact['pending_reference'] === null
                : $fact['pending_reference'] !== null)
        ) {
            throw new \InvalidArgumentException();
        }
        if ($fact['pending_reference'] !== null) {
            AttendanceCosts::text($fact['pending_reference'], 200);
        }
        $entries = $active = $replacements = [];
        foreach ($fact['entries'] as $entry) {
            LedgerSchema::keys($entry, [...self::ENTRY, 'voided_on']);
            new EntityId($entry['id']);
            EligibilityRules::date($entry['occurred_on']);
            foreach (['source_reference', 'evidence_reference', 'cod_reference'] as $key) {
                AttendanceCosts::text($entry[$key], 200);
            }
            if (
                isset($entries[$entry['id']]) || !in_array($entry['kind'], ['payment', 'return'], true) ||
                !is_int($entry['amount_minor']) || $entry['amount_minor'] < 1 || $entry['amount_minor'] > 99999999 ||
                $entry['occurred_on'] < $d['year'] . '-07-01' || $entry['occurred_on'] > $fact['reviewed_on'] ||
                ($entry['kind'] === 'payment' && $entry['occurred_on'] > ($d['year'] + 1) . '-06-30') ||
                !is_bool($entry['voided']) ||
                ($entry['voided'] ? ($entry['void_reason'] === null || $entry['voided_on'] === null)
                    : ($entry['void_reason'] !== null || $entry['voided_on'] !== null))
            ) {
                throw new \InvalidArgumentException(trans(
                    'Retain distinct actual completed payment/return observations.'
                ));
            }
            if ($entry['voided']) {
                AttendanceCosts::text($entry['void_reason'], 200);
                EligibilityRules::date($entry['voided_on']);
                if ($entry['voided_on'] < $entry['occurred_on'] || $entry['voided_on'] > $fact['reviewed_on']) {
                    throw new \InvalidArgumentException();
                }
            } else {
                $key = $entry['kind'] . ':' . trim($entry['source_reference']);
                if (isset($active[$key])) {
                    throw new \InvalidArgumentException(trans('Do not count the same external observation twice.'));
                }
                $active[$key] = true;
            }
            if ($entry['replaces_id'] !== null) {
                new EntityId($entry['replaces_id']);
                if (isset($replacements[$entry['replaces_id']])) {
                    throw new \InvalidArgumentException();
                }
                $replacements[$entry['replaces_id']] = $entry['id'];
            }
            $entries[$entry['id']] = $entry;
        }
        $payments = $returned = [];
        $gross = $returns = 0;
        foreach ($entries as $entry) {
            if ($entry['replaces_id'] !== null) {
                $old = $entries[$entry['replaces_id']] ?? throw new \InvalidArgumentException();
                if (!$old['voided'] || $old['id'] === $entry['id'] || $old['kind'] !== $entry['kind']) {
                    throw new \InvalidArgumentException();
                }
            }
            if ($entry['kind'] === 'payment') {
                if ($entry['parent_id'] !== null) {
                    throw new \InvalidArgumentException();
                }
                if (!$entry['voided']) {
                    $payments[$entry['id']] = $entry;
                    $gross += $entry['amount_minor'];
                }
            } else {
                if (!is_string($entry['parent_id'])) {
                    throw new \InvalidArgumentException();
                }
                new EntityId($entry['parent_id']);
                $parent = $entries[$entry['parent_id']] ?? throw new \InvalidArgumentException();
                if ($parent['kind'] !== 'payment' || $entry['occurred_on'] < $parent['occurred_on']) {
                    throw new \InvalidArgumentException();
                }
                if (!$entry['voided']) {
                    $returned[] = $entry;
                }
            }
        }
        $allocated = [];
        foreach ($returned as $entry) {
            $parent = $payments[$entry['parent_id']] ?? throw new \InvalidArgumentException(trans(
                'Link each completed return allocation to its actual active disbursement.'
            ));
            $allocated[$parent['id']] = ($allocated[$parent['id']] ?? 0) + $entry['amount_minor'];
            if ($entry['occurred_on'] < $parent['occurred_on'] || $allocated[$parent['id']] > $parent['amount_minor']) {
                throw new \InvalidArgumentException(trans(
                    'Return allocations cannot predate or exceed the disbursement.'
                ));
            }
            $returns += $entry['amount_minor'];
        }
        return ['gross_minor' => $gross, 'returned_minor' => $returns, 'net_minor' => $gross - $returns,
            'status' => $gross === $returns && !$fact['pending'] ? 'net_zero' : 'follow_up', 'currency' => 'USD'];
    }

    public static function create(array $input, array $record, string $today): array
    {
        LedgerSchema::keys($input, self::INPUTS);
        self::scope($record['definition']);
        $old = array_column(
            $record['definition']['pell_review']['payment_reconciliation']['entries'] ?? [],
            null,
            'id'
        );
        $entries = [];
        if (!is_array($input['entries']) || !array_is_list($input['entries']) || count($input['entries']) > 20) {
            throw new \InvalidArgumentException();
        }
        foreach ($input['entries'] as $entry) {
            LedgerSchema::keys($entry, self::ENTRY);
            $entry['voided_on'] = $entry['voided'] ? ($old[$entry['id']]['voided_on'] ?? $today) : null;
            $entries[] = $entry;
        }
        usort($entries, static fn(array $a, array $b): int => strcmp($a['id'], $b['id']));
        $fact = array_replace($input, ['entries' => $entries, 'reviewed_on' => $today,
            'basis' => ['version' => $record['version'],
                'event_id' => $record['history'][$record['version'] - 1]['event_id'],
                'source_hash' => LedgerSchema::hash($record['definition'])],
            'rules' => self::catalog($record['definition']['year'])]);
        $fact['result'] = self::calculate($fact, $record['definition']);
        return $fact;
    }

    public static function apply(array $before, array $fact): array
    {
        $after = $before;
        $after['action_on'] = $fact['reviewed_on'];
        $after['pell_review']['payment_reconciliation'] = $fact;
        if (array_key_exists('institutional_correction', $after['pell_review'])) {
            $after['pell_review']['institutional_correction'] = null;
        }
        return $after;
    }

    public static function sameCalculation(array $before, array $after): bool
    {
        $expected = $before;
        $expected['action_on'] = $after['action_on'];
        unset($expected['pell_review']['payment_reconciliation'], $after['pell_review']['payment_reconciliation']);
        unset($expected['pell_review']['institutional_correction'], $after['pell_review']['institutional_correction']);
        return LedgerSchema::hash($expected) === LedgerSchema::hash($after);
    }

    public static function validate(array $fact, array $d): void
    {
        LedgerSchema::keys($fact, [...self::INPUTS, 'reviewed_on', 'basis', 'rules', 'result']);
        LedgerSchema::keys($fact['basis'], ['version', 'event_id', 'source_hash']);
        new EntityId($fact['basis']['event_id']);
        if (!$d['voided']) {
            self::scope($d);
        }
        if (
            !is_int($fact['basis']['version']) || $fact['basis']['version'] < 1 || $fact['basis']['version'] > 63 ||
            !is_string($fact['basis']['source_hash']) ||
            preg_match('/^[a-f0-9]{64}$/D', $fact['basis']['source_hash']) !== 1 ||
            $fact['reviewed_on'] < $d['reviewed_on'] || $fact['reviewed_on'] > $d['action_on'] ||
            LedgerSchema::hash($fact['result']) !== LedgerSchema::hash(self::calculate($fact, $d))
        ) {
            throw new \InvalidArgumentException();
        }
    }

    public static function transition(?array $before, array $after, ?array $previous): void
    {
        $fact = $after['pell_review']['payment_reconciliation'] ?? null;
        if ($fact === null || $after['voided']) {
            return;
        }
        if ($before !== null && PellInstitutionalCorrection::onlyCorrectionChanged($before, $after)) {
            return;
        }
        if (
            $before === null || $previous === null || !self::sameCalculation($before, $after) ||
            $fact['reviewed_on'] < $before['action_on'] ||
            LedgerSchema::hash($fact['basis']) !== LedgerSchema::hash(['version' => $previous['version'],
                'event_id' => $previous['event_id'], 'source_hash' => LedgerSchema::hash($before)])
        ) {
            throw new \InvalidArgumentException(trans(
                'Preserve the genuine preceding calculation and payment evidence.'
            ));
        }
        self::scope($before);
        $old = array_column($before['pell_review']['payment_reconciliation']['entries'] ?? [], null, 'id');
        $new = array_column($fact['entries'], null, 'id');
        foreach ($old as $id => $entry) {
            $replacement = $new[$id] ?? throw new \InvalidArgumentException(trans(
                'Retain each original observation; use an attributed void or linked correction.'
            ));
            $mutable = $entry['voided'] ? [] : ['voided' => true, 'void_reason' => true, 'voided_on' => true];
            if (
                LedgerSchema::hash(array_diff_key($entry, $mutable)) !==
                LedgerSchema::hash(array_diff_key($replacement, $mutable))
            ) {
                throw new \InvalidArgumentException(trans(
                    'Record changed evidence as a linked replacement observation.'
                ));
            }
        }
        foreach ($new as $id => $entry) {
            if (
                !isset($old[$id]) && ($entry['voided'] ||
                ($entry['replaces_id'] !== null && !isset($old[$entry['replaces_id']])))
            ) {
                throw new \InvalidArgumentException();
            }
        }
    }
}
