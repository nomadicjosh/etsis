<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

final class PellDisbursementReportRules
{
    public const array FLAGS = ['source_qualified', 'federal_inventory_qualified', 'number_qualified',
        'program_qualified', 'enrollment_qualified', 'eligibility_qualified', 'replacement_qualified',
        'timing_qualified', 'qualified'];
    public const array FIELDS = ['purpose', 'origin_id', 'previous_id', 'number', 'credit_ids',
        'enrollment_school_code', 'enrollment_status', 'enrollment_intensity', 'program', 'awareness_on',
            'reference', ...self::FLAGS];

    public static function facts(#[\SensitiveParameter] array $f, int $year, string $today): void
    {
        LedgerSchema::keys($f, self::FIELDS);
        if (
            $year !== 2026 || $f['purpose'] !== 'disbursement' || !is_int($f['number']) ||
            $f['number'] < 1 || $f['number'] > 20 || !is_array($f['credit_ids']) ||
            !array_is_list($f['credit_ids']) || $f['credit_ids'] === [] || count($f['credit_ids']) > 63 ||
            count(array_unique($f['credit_ids'], SORT_REGULAR)) !== count($f['credit_ids'])
        ) {
            throw new InvalidArgumentException();
        }
        new EntityId($f['origin_id']);
        if ($f['previous_id'] !== null) {
            new EntityId($f['previous_id']);
        }
        foreach ($f['credit_ids'] as $id) {
            if (!is_string($id)) {
                throw new InvalidArgumentException();
            }
            new EntityId($id);
        }
        if (
            !is_string($f['enrollment_school_code']) ||
            preg_match('/^[0-9]{8}$/D', $f['enrollment_school_code']) !== 1 ||
            !in_array($f['enrollment_status'], ['F', 'Q', 'H', 'W', 'A'], true) ||
            !is_int($f['enrollment_intensity']) || $f['enrollment_intensity'] < 0 ||
            $f['enrollment_intensity'] > 100
        ) {
            throw new InvalidArgumentException();
        }
        EligibilityRules::date($f['awareness_on']);
        if ($f['awareness_on'] > (new \DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d')) {
            throw new InvalidArgumentException();
        }
        SapRules::text($f['reference'], 200);
        self::program($f['program']);
        foreach (self::FLAGS as $key) {
            if ($f[$key] !== true) {
                throw new InvalidArgumentException(trans('Qualify the actual financial and federal reporting ' .
                    'inventory.'));
            }
        }
    }

    public static function program(#[\SensitiveParameter] array $p): void
    {
        LedgerSchema::keys($p, ['cip_code', 'cip_year', 'credential', 'special', 'length_unit', 'length',
            'academic_weeks']);
        if (
            !is_string($p['cip_code']) || preg_match('/^[0-9]{2}\.[0-9]{4}$/D', $p['cip_code']) !== 1 ||
            $p['cip_year'] !== 2020 || !in_array($p['credential'], [1, 2, 3, 4, 99], true) ||
            !in_array($p['special'], ['A', 'B', 'N', 'P', 'T', 'U'], true) ||
            !in_array($p['length_unit'], ['years', 'months', 'weeks'], true)
        ) {
            throw new InvalidArgumentException(trans('Use the actual qualified original program reporting ' .
                'definitions.'));
        }
        foreach (['length', 'academic_weeks'] as $key) {
            if (
                !is_string($p[$key]) || preg_match('/^(0|[1-9][0-9]{0,2})\.[0-9]{3}$/D', $p[$key]) !== 1 ||
                \Brick\Math\BigRational::of($p[$key])->isLessThanOrEqualTo(0) ||
                ($key === 'length' && $p['length_unit'] !== 'weeks' &&
                    \Brick\Math\BigRational::of($p[$key])->isGreaterThan('99.999'))
            ) {
                throw new InvalidArgumentException();
            }
        }
    }

    public static function preparation(#[\SensitiveParameter] array $r): void
    {
        LedgerSchema::keys($r['basis'], ['origin', 'previous', 'previous_source', 'financial_hash', 'institution_hash',
            'inventory_hash', 'reduction_events', 'software']);
        FederalExchangeRules::position($r['basis']['origin']);
        if ($r['basis']['origin']['id'] !== $r['facts']['origin_id']) {
            throw new InvalidArgumentException();
        }
        if ($r['basis']['previous'] !== null) {
            FederalExchangeRules::position($r['basis']['previous']);
        }
        if (
            !in_array($r['basis']['previous_source'], [null, 'school', 'web'], true) ||
            ($r['basis']['previous_source'] === null &&
                ($r['basis']['previous'] !== null || $r['facts']['previous_id'] !== null)) ||
            ($r['basis']['previous_source'] !== null &&
                ($r['facts']['previous_id'] === null || $r['basis']['previous'] === null)) ||
            ($r['basis']['previous_source'] === 'school' &&
                $r['basis']['previous']['id'] !== $r['facts']['previous_id']) ||
            ($r['basis']['previous_source'] === 'web' &&
                $r['basis']['previous']['id'] !== $r['facts']['origin_id'])
        ) {
            throw new InvalidArgumentException();
        }
        foreach (['financial_hash', 'institution_hash', 'inventory_hash'] as $key) {
            if (!is_string($r['basis'][$key]) || preg_match('/^[a-f0-9]{64}$/D', $r['basis'][$key]) !== 1) {
                throw new InvalidArgumentException();
            }
        }
        LedgerSchema::keys($r['basis']['software'], ['provider', 'version']);
        SapRules::text($r['basis']['software']['provider'], 10);
        SapRules::text($r['basis']['software']['version'], 6);
        $p = $r['preview'];
        LedgerSchema::keys($p, ['year', 'financial_award_year', 'amount_minor', 'attendance_cost_minor',
            'fps_transaction_number', 'enrollment_date', 'student_eligibility_code', 'verification_status',
            'additional_eligibility', 'ssn_last_four', 'currency', 'no_disbursements', 'disbursement']);
        $a = $p['disbursement'];
        $reductions = self::reductionEvents($r['basis']['reduction_events'], $r['facts']['credit_ids']);
        LedgerSchema::keys($a, ['number', 'sequence', 'previous_sequence', 'previous_id', 'credit_ids', 'disbursed_on',
            'period_starts_on', 'period_ends_on', 'amount_minor', 'gross_minor', 'reduced_minor',
            'awareness_on', 'reporting_due_on', 'timeliness', 'reviewed_on', 'timezone']);
        if (
            $p['year'] !== $r['year'] || $p['financial_award_year'] !== $r['year'] + 1 ||
            !is_int($p['amount_minor']) || $p['amount_minor'] < 1 || $p['amount_minor'] > 99999999 ||
            !is_int($p['attendance_cost_minor']) || $p['attendance_cost_minor'] < 1 ||
            $p['attendance_cost_minor'] > 9999999999 || !is_int($p['fps_transaction_number']) ||
            $p['fps_transaction_number'] < 1 || $p['fps_transaction_number'] > 99 ||
            !is_bool($p['additional_eligibility']) || !is_string($p['ssn_last_four']) ||
            preg_match('/^[0-9]{4}$/D', $p['ssn_last_four']) !== 1 || $p['currency'] !== 'USD' ||
                $p['no_disbursements'] !== false ||
            $a['number'] !== $r['facts']['number'] || $a['previous_id'] !== $r['facts']['previous_id'] ||
            $a['credit_ids'] !== $r['facts']['credit_ids'] || $a['awareness_on'] !== $r['facts']['awareness_on'] ||
            !is_int($a['sequence']) || $a['sequence'] < 1 || $a['sequence'] > 65 ||
            ($a['previous_sequence'] !== null && (!is_int($a['previous_sequence']) ||
                $a['previous_sequence'] < 1 || $a['previous_sequence'] > 99)) ||
            !is_int($a['gross_minor']) || $a['gross_minor'] < 1 || $a['gross_minor'] > 99999999 ||
            !is_int($a['reduced_minor']) || $a['reduced_minor'] < 0 ||
            array_sum(array_map(array_sum(...), $reductions)) !== $a['reduced_minor'] ||
            $a['amount_minor'] !== $a['gross_minor'] - $a['reduced_minor'] || $a['amount_minor'] < 0 ||
            ($a['previous_sequence'] === null && $a['amount_minor'] === 0) ||
            ($a['previous_id'] === null && ($a['sequence'] !== 1 || $a['previous_sequence'] !== null))
        ) {
            throw new InvalidArgumentException();
        }
        foreach (
            ['disbursed_on', 'period_starts_on', 'period_ends_on', 'awareness_on', 'reporting_due_on',
            'reviewed_on'] as $key
        ) {
            EligibilityRules::date($a[$key]);
        }
        new \DateTimeZone($a['timezone']);
        if (
            $a['period_starts_on'] >= $a['period_ends_on'] || $a['disbursed_on'] > $a['reviewed_on'] ||
            $a['awareness_on'] < $a['disbursed_on'] || $a['awareness_on'] > $a['reviewed_on'] ||
            $a['timeliness'] !== ($a['reviewed_on'] > $a['reporting_due_on'] ? 'late' : 'within_window')
        ) {
            throw new InvalidArgumentException();
        }
    }

    public static function reductionEvents(
        #[\SensitiveParameter] array $events,
        #[\SensitiveParameter] array $creditIds
    ): array {
        if (!array_is_list($events) || count($events) > 1000) {
            throw new InvalidArgumentException();
        }
        $result = [];
        foreach ($events as $row) {
            LedgerSchema::keys($row, ['credit_id', 'event_id', 'amount_minor']);
            new EntityId($row['credit_id']);
            new EntityId($row['event_id']);
            if (
                !in_array($row['credit_id'], $creditIds, true) ||
                isset($result[$row['credit_id']][$row['event_id']]) ||
                !is_int($row['amount_minor']) || $row['amount_minor'] < 1 || $row['amount_minor'] > 99999999
            ) {
                throw new InvalidArgumentException();
            }
            $result[$row['credit_id']][$row['event_id']] = $row['amount_minor'];
        }
        return $result;
    }
}
