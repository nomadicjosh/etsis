<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use InvalidArgumentException;

/** Only typed, allowlisted disbursement facts leave protected COD artifact custody. */
final class PellCorrectedValueRules
{
    public const array FIELDS = ['amount_minor', 'disbursed_on', 'actual', 'sequence',
        'period_starts_on', 'period_ends_on', 'enrollment_school_code', 'enrollment_status',
        'enrollment_intensity', 'program.cip_code', 'program.cip_year', 'program.credential',
        'program.special', 'program.length_years', 'program.length_months', 'program.length_weeks',
        'program.academic_weeks'];

    public static function descriptor(#[\SensitiveParameter] array $d): void
    {
        LedgerSchema::keys($d, ['status', 'process_on', 'values', 'edits', 'echo_conflicts']);
        if (
            !in_array($d['status'], ['complete', 'incomplete', 'unsupported', 'contradictory'], true) ||
            !is_array($d['edits']) || !array_is_list($d['edits']) || count($d['edits']) > 100 ||
            !is_array($d['echo_conflicts']) || !array_is_list($d['echo_conflicts']) ||
            count($d['echo_conflicts']) > count(self::FIELDS)
        ) {
            throw new InvalidArgumentException();
        }
        if ($d['process_on'] !== null) {
            EligibilityRules::date($d['process_on']);
        }
        foreach ($d['echo_conflicts'] as $field) {
            if (!in_array($field, self::FIELDS, true)) {
                throw new InvalidArgumentException();
            }
        }
        foreach ($d['edits'] as $edit) {
            LedgerSchema::keys($edit, ['code', 'field', 'state', 'value']);
            if (
                ($edit['code'] !== null && (!is_string($edit['code']) ||
                    preg_match('/^[0-9]{1,3}$/D', $edit['code']) !== 1)) ||
                ($edit['field'] !== null && !in_array($edit['field'], self::FIELDS, true)) ||
                !in_array($edit['state'], ['value', 'unreported', 'nil', 'invalid', 'unsupported'], true) ||
                ($edit['state'] !== 'value' && $edit['value'] !== null)
            ) {
                throw new InvalidArgumentException();
            }
            if ($edit['state'] === 'value') {
                if ($edit['code'] === null) {
                    throw new InvalidArgumentException();
                }
                self::value($edit['field'], $edit['value']);
            }
        }
        $v = $d['values'];
        LedgerSchema::keys($v, ['number', 'sequence', 'previous_sequence', 'amount_minor', 'disbursed_on', 'actual',
            'period_starts_on', 'period_ends_on', 'reporting']);
        if (
            !is_int($v['number']) || $v['number'] < 1 || $v['number'] > 99 ||
            ($v['previous_sequence'] !== null && (!is_int($v['previous_sequence']) ||
                $v['previous_sequence'] < 1 || $v['previous_sequence'] > 99))
        ) {
            throw new InvalidArgumentException();
        }
        foreach (['sequence', 'amount_minor', 'disbursed_on', 'actual', 'period_starts_on', 'period_ends_on'] as $key) {
            if ($v[$key] !== null) {
                self::value($key, $v[$key]);
            } elseif ($d['status'] === 'complete') {
                throw new InvalidArgumentException();
            }
        }
        LedgerSchema::keys($v['reporting'], ['enrollment_school_code', 'enrollment_status', 'enrollment_intensity',
            'program']);
        foreach (['enrollment_school_code', 'enrollment_status', 'enrollment_intensity'] as $key) {
            if ($v['reporting'][$key] !== null) {
                self::value($key, $v['reporting'][$key]);
            } elseif ($d['status'] === 'complete') {
                throw new InvalidArgumentException();
            }
        }
        if ($d['status'] === 'complete') {
            if (
                $d['process_on'] === null || $d['edits'] === [] || $d['echo_conflicts'] !== [] ||
                array_any($d['edits'], static fn(array $e): bool => $e['state'] !== 'value')
            ) {
                throw new InvalidArgumentException();
            }
            PellDisbursementReportRules::program($v['reporting']['program']);
            if ($v['period_starts_on'] >= $v['period_ends_on']) {
                throw new InvalidArgumentException();
            }
        } elseif ($v['reporting']['program'] !== null) {
            PellDisbursementReportRules::program($v['reporting']['program']);
        }
    }

    public static function value(string $field, #[\SensitiveParameter] mixed $value): void
    {
        $valid = match ($field) {
            'amount_minor' => is_int($value) && $value >= 0 && $value <= 99999999999,
            'sequence' => is_int($value) && $value >= 1 && $value <= 99,
            'actual' => is_bool($value),
            'disbursed_on', 'period_starts_on', 'period_ends_on' => is_string($value) && self::date($value),
            'enrollment_school_code' => is_string($value) && preg_match('/^[0-9]{8}$/D', $value) === 1,
            'enrollment_status' => in_array($value, ['F', 'Q', 'H', 'L', 'W', 'A'], true),
            'enrollment_intensity' => is_int($value) && $value >= 0 && $value <= 100,
            'program.cip_code' => is_string($value) && preg_match('/^[0-9]{2}\.[0-9]{4}$/D', $value) === 1,
            'program.cip_year' => $value === 2020,
            'program.credential' => in_array($value, [1, 2, 3, 4, 99], true),
            'program.special' => in_array($value, ['A', 'B', 'N', 'P', 'T', 'U'], true),
            'program.length_years', 'program.length_months', 'program.length_weeks', 'program.academic_weeks' =>
            is_string($value) && preg_match('/^(0|[1-9][0-9]{0,2})\.[0-9]{3}$/D', $value) === 1,
            default => false,
        };
        if (!$valid) {
            throw new InvalidArgumentException();
        }
    }

    private static function date(string $date): bool
    {
        try {
            EligibilityRules::date($date);
            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }
}
