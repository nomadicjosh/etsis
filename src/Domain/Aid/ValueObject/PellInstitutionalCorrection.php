<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Qualified institutional-error responsibility and external completion, without collection or money movement. */
final class PellInstitutionalCorrection
{
    public const array INPUTS = ['discovered_on', 'reference', 'error_qualified', 'qualified',
        'completed', 'completed_on', 'completion_reference', 'completion_qualified'];

    public static function catalog(int $year): array
    {
        if ($year !== 2026) {
            throw new \InvalidArgumentException(trans(
                'No reviewed institutional Pell correction rules exist for this year.'
            ));
        }
        return ['year' => $year, 'edition' => 'fsa-2026-2027-pell-school-error-2026-12-01',
            'reviewed_on' => '2026-12-01', 'method' => 'institutional_error_zero_award',
            'reference' => 'https://www.ecfr.gov/current/title-34/section-690.79'];
    }

    public static function scope(array $d): void
    {
        PellPaymentReconciliation::scope($d);
        $pell = $d['pell_review'];
        if (
            ($pell['payment_reconciliation']['result']['gross_minor'] ?? 0) <= 0 ||
            ($pell['recalculation']['year_review'] ?? null) === null
        ) {
            throw new \InvalidArgumentException(trans(
                'Coordinate the award-year calculations and review actual completed payments first.'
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
        EligibilityRules::date($fact['discovered_on']);
        $reconciliation = $d['pell_review']['payment_reconciliation'];
        $active = array_values(array_filter($reconciliation['entries'], static fn(array $e): bool => !$e['voided']));
        $payments = array_values(array_filter($active, static fn(array $e): bool => $e['kind'] === 'payment'));
        if (
            $rules['year'] !== $d['year'] || $rules['method'] !== 'institutional_error_zero_award' ||
            $rules['reviewed_on'] > $fact['reviewed_on'] || $fact['error_qualified'] !== true ||
            $fact['qualified'] !== true || !is_bool($fact['completed']) || !is_bool($fact['completion_qualified']) ||
            $reconciliation['reviewed_on'] !== $fact['reviewed_on'] || $payments === [] ||
            $fact['discovered_on'] < min(array_column($payments, 'occurred_on')) ||
            $fact['discovered_on'] > $fact['reviewed_on']
        ) {
            throw new \InvalidArgumentException(trans(
                'Retain a qualified school-error finding over same-day payment evidence.'
            ));
        }
        if ($fact['completed']) {
            EligibilityRules::date($fact['completed_on']);
            AttendanceCosts::text($fact['completion_reference'], 200);
            if (
                !$fact['completion_qualified'] || $reconciliation['pending'] ||
                $reconciliation['result']['net_minor'] !== 0 ||
                $fact['completed_on'] < max(array_column($active, 'occurred_on')) ||
                $fact['completed_on'] < $fact['discovered_on'] || $fact['completed_on'] > $fact['reviewed_on']
            ) {
                throw new \InvalidArgumentException(trans(
                    'Completion requires full matched cash/COD evidence, no pending work and actual completion details.'
                ));
            }
        } elseif (
            $fact['completed_on'] !== null || $fact['completion_reference'] !== null || $fact['completion_qualified']
        ) {
            throw new \InvalidArgumentException();
        }
        $result = $reconciliation['result'];
        return ['responsibility' => 'institution', 'overpayment_minor' => $result['gross_minor'],
            'returned_minor' => $result['returned_minor'], 'remaining_minor' => $result['net_minor'],
            'status' => $fact['completed'] ? 'completion_recorded' : 'action_required',
            'student_title_iv_debt' => false, 'federal_referral' => false, 'currency' => 'USD'];
    }

    public static function create(array $input, array $record, string $today): array
    {
        LedgerSchema::keys($input, self::INPUTS);
        self::scope($record['definition']);
        $fact = $input + ['reviewed_on' => $today, 'basis' => [
            'version' => $record['version'], 'event_id' => $record['history'][$record['version'] - 1]['event_id'],
            'source_hash' => LedgerSchema::hash($record['definition']),
        ], 'rules' => self::catalog($record['definition']['year'])];
        $fact['result'] = self::calculate($fact, $record['definition']);
        return $fact;
    }

    public static function apply(array $before, ?array $fact, string $today): array
    {
        $after = $before;
        $after['action_on'] = $today;
        $after['pell_review']['institutional_correction'] = $fact;
        return $after;
    }

    public static function sameEvidence(array $before, array $after): bool
    {
        $before['action_on'] = $after['action_on'];
        unset($before['pell_review']['institutional_correction'], $after['pell_review']['institutional_correction']);
        return LedgerSchema::hash($before) === LedgerSchema::hash($after);
    }

    public static function onlyCorrectionChanged(array $before, array $after): bool
    {
        return self::sameEvidence($before, $after) &&
        LedgerSchema::hash($before['pell_review']['institutional_correction'] ?? null) !==
        LedgerSchema::hash($after['pell_review']['institutional_correction'] ?? null);
    }

    public static function validate(array $fact, array $d): void
    {
        LedgerSchema::keys($fact, [...self::INPUTS, 'reviewed_on', 'basis', 'rules', 'result']);
        LedgerSchema::keys($fact['basis'], ['version', 'event_id', 'source_hash']);
        new EntityId($fact['basis']['event_id']);
        self::scope(array_replace($d, ['voided' => false]));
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
        $fact = $after['pell_review']['institutional_correction'] ?? null;
        if ($fact === null || $after['voided']) {
            return;
        }
        if (
            $before === null || $previous === null || !self::sameEvidence($before, $after) ||
            $fact['reviewed_on'] < $before['action_on'] ||
            LedgerSchema::hash($fact['basis']) !== LedgerSchema::hash(['version' => $previous['version'],
                'event_id' => $previous['event_id'], 'source_hash' => LedgerSchema::hash($before)])
        ) {
            throw new \InvalidArgumentException(trans(
                'Preserve the actual preceding institutional correction evidence.'
            ));
        }
    }
}
