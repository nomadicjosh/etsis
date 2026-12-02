<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Exact institutional standards applied to documented cumulative measurements, not an aid award. */
final class SapRules
{
    public const array POLICY = ['name', 'level', 'unit', 'program_length_milli', 'minimum_gpa_milli',
        'pace_numerator', 'pace_denominator', 'maximum_numerator', 'maximum_denominator',
        'frequency', 'policy_reference', 'active'];
    public const array MEASURES = ['attempted_milli', 'completed_milli', 'remaining_milli', 'gpa_milli',
        'evidence_reference', 'complete_review', 'evaluated_on'];

    public static function text(#[\SensitiveParameter] mixed $value, int $maximum, bool $multiline = false): void
    {
        if (
            !is_string($value) || !mb_check_encoding($value, 'UTF-8') || trim($value) === '' ||
            mb_strlen($value) > $maximum ||
                preg_match($multiline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/', $value)
        ) {
            throw new \InvalidArgumentException(trans(
                'Provide SAP text within the stated limit; exclude private documents.'
            ));
        }
    }
    private static function date(mixed $value): void
    {
        $parsed = is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
        if ($parsed === false || $parsed->format('Y-m-d') !== $value) {
            throw new \InvalidArgumentException(trans('Use a valid SAP review date.'));
        }
    }
    private static function integer(mixed $n, int $min, int $max): void
    {
        if (!is_int($n) || $n < $min || $n > $max) {
            throw new \InvalidArgumentException(trans('Use a whole number within the stated SAP limits.'));
        }
    }
    public static function validate(array $d): void
    {
        if (($d['kind'] ?? null) === 'schedule') {
            SapPolicyRules::schedule($d);
            return;
        }
        if (($d['kind'] ?? null) === 'policy') {
            LedgerSchema::keys($d, ['kind', 'program', ...self::POLICY,
                 ...(array_key_exists('outcomes', $d) ? ['outcomes'] : []),
                 ...(array_key_exists('coursework', $d) ? ['coursework'] : []),
                 ...(array_key_exists('academic_years', $d) ? ['academic_years'] : []),
                 ...(array_key_exists('progression', $d) ? ['progression'] : [])]);
            if (array_key_exists('progression', $d)) {
                SapPolicyRules::progression($d['progression']);
            }
            if (array_key_exists('academic_years', $d)) {
                SapAcademicYears::policy($d);
            }
            if (array_key_exists('coursework', $d)) {
                SapCourseworkRules::policy($d['coursework']);
            }
            if (array_key_exists('outcomes', $d)) {
                SapOutcomeRules::policy($d);
            }
            LedgerSchema::keys($d['program'], ['id', 'code', 'title']);
            new EntityId($d['program']['id']);
            self::text($d['program']['code'], 80);
            self::text($d['program']['title'], 255);
            self::text($d['name'], 120);
            self::text($d['policy_reference'], 100);
            if (
                !is_bool($d['active']) || !in_array($d['level'], ['undergraduate', 'graduate'], true) ||
                !in_array($d['unit'], ['semester', 'quarter'], true) ||
                !in_array($d['frequency'], ['payment_period', 'annual'], true)
            ) {
                throw new \InvalidArgumentException(trans('Choose a supported credit-based SAP policy scope.'));
            }
            self::integer($d['program_length_milli'], 1, 1000000);
            self::integer($d['minimum_gpa_milli'], 0, 10000);
            foreach (['pace_numerator', 'pace_denominator', 'maximum_numerator', 'maximum_denominator'] as $key) {
                self::integer($d[$key], 1, 1000);
            }
            if (
                $d['pace_numerator'] > $d['pace_denominator'] ||
                $d['maximum_numerator'] < $d['maximum_denominator'] ||
                ($d['level'] === 'undergraduate' && $d['maximum_numerator'] * 2 > $d['maximum_denominator'] * 3)
            ) {
                throw new \InvalidArgumentException(trans(
                    'Pace cannot exceed 100%; undergraduate maximum timeframe cannot exceed ' .
                    '150%.'
                ));
            }
            return;
        }
        LedgerSchema::keys($d, ['kind', 'name', 'program', 'student_id', 'person_id', 'pursuit_id', 'term',
            'policy', 'measures', 'result', 'voided',
            ...(array_key_exists('coursework', $d) ? ['coursework'] : []),
            ...(array_key_exists('selection', $d) ? ['selection'] : [])]);
        if ($d['kind'] !== 'student' || !is_bool($d['voided'])) {
            throw new \InvalidArgumentException();
        }
        foreach (['student_id', 'person_id', 'pursuit_id'] as $key) {
            new EntityId($d[$key]);
        }
        LedgerSchema::keys($d['policy'], ['id', 'version', 'event_id', 'definition']);
        new EntityId($d['policy']['id']);
        new EntityId($d['policy']['event_id']);
        self::integer($d['policy']['version'], 1, 64);
        $p = $d['policy']['definition'];
        if (($p['kind'] ?? null) !== 'policy') {
            throw new \InvalidArgumentException();
        }
        self::validate($p);
        LedgerSchema::keys($d['term'], ['id', 'code', 'starts_on', 'ends_on']);
        new EntityId($d['term']['id']);
        self::text($d['term']['code'], 80);
        self::date($d['term']['starts_on']);
        self::date($d['term']['ends_on']);
        if (
            $d['term']['starts_on'] > $d['term']['ends_on'] ||
             $d['program'] !== $p['program'] || $d['name'] !== $p['name']
        ) {
            throw new \InvalidArgumentException();
        }
        $m = $d['measures'];
        if (array_key_exists('selection', $d)) {
            SapPolicyRules::selection($d['selection'], $d);
        }
        if (array_key_exists('coursework', $d)) {
            if (!isset($p['coursework'])) {
                throw new \InvalidArgumentException();
            }
            SapCourseworkRules::validate($d['coursework'], $p['coursework']);
            if ($d['coursework']['calculated_on'] !== $m['evaluated_on']) {
                throw new \InvalidArgumentException(trans(
                    'Use the actual calculation date for recorded SAP coursework; historical ' .
                    'calculations are not inferred.'
                ));
            }
            foreach (['attempted_milli', 'completed_milli', 'gpa_milli'] as $key) {
                if ($m[$key] !== $d['coursework']['totals'][$key]) {
                    throw new \InvalidArgumentException();
                }
            }
            foreach ($d['coursework']['rows'] as $row) {
                if (
                    ($row['disposition'] === 'future_period') !== ($row['period']['ends_on'] > $d['term']['ends_on']) &&
                    !in_array($row['disposition'], ['voided', 'audit', 'ceu'], true)
                ) {
                    throw new \InvalidArgumentException();
                }
            }
        }
        LedgerSchema::keys($m, [...self::MEASURES,
            ...(array_key_exists('academic_year_review', $m) ? ['academic_year_review'] : [])]);
        SapAcademicYears::review($p, $m);
        foreach (['attempted_milli', 'completed_milli', 'remaining_milli'] as $key) {
            self::integer($m[$key], 0, 10000000);
        }
        if ($m['completed_milli'] > $m['attempted_milli'] || $m['complete_review'] !== true) {
            throw new \InvalidArgumentException(trans(
                'Confirm a complete cumulative review; completed credits cannot exceed ' .
                'attempted credits.'
            ));
        }
        if ($m['gpa_milli'] !== null) {
            self::integer($m['gpa_milli'], 0, 10000);
        }
        self::text($m['evidence_reference'], 100);
        self::date($m['evaluated_on']);
        if (
            $m['evaluated_on'] < $d['term']['ends_on'] ||
             LedgerSchema::hash(self::calculate($p, $m, $d['voided'])) !== LedgerSchema::hash($d['result'])
        ) {
            throw new \InvalidArgumentException(trans(
                'Evaluate the completed review period using the retained SAP standards.'
            ));
        }
    }
    public static function calculate(array $p, array $m, bool $voided = false): array
    {
        $standards = SapPolicyRules::standards($p, $m);
        // Cross multiplication avoids rounding 2/3 into a different institutional rule.
        $pace = $m['attempted_milli'] === 0 ? null :
        $m['completed_milli'] * $standards['pace_denominator'] >=
        $m['attempted_milli'] * $standards['pace_numerator'];
        $gpa = $m['gpa_milli'] === null ? null : $m['gpa_milli'] >= $standards['minimum_gpa_milli'];
        $years = SapAcademicYears::result($p, $m);
        if (($years['second_year_applies'] ?? false) && $gpa !== false) {
            $gpa = $years['second_year_met'];
        }
        $maximum = ($m['attempted_milli'] + $m['remaining_milli']) * $p['maximum_denominator'] <=
        $p['program_length_milli'] * $p['maximum_numerator'];
        $status = in_array(false, [$pace, $gpa, $maximum], true) ? 'standards_not_met' :
        (in_array(null, [$pace, $gpa], true) ? 'not_evaluable' : 'standards_met');
        return ['pace_met' => $pace, 'gpa_met' => $gpa, 'timeframe_met' => $maximum,
             'status' => $voided ? 'voided' : $status,
             ...($years === null ? [] : ['academic_years' => $years]),
             ...isset($p['progression']) ? ['progression' => $standards] : []];
    }
    public static function transition(?array $old, array $d): void
    {
        self::validate($d);
        if ($old === null) {
            if (($d['voided'] ?? false) === true) {
                throw new \InvalidArgumentException(trans('Record a void only against an existing SAP assessment.'));
            }
            return;
        }
        if ($old['kind'] !== $d['kind']) {
            throw new \InvalidArgumentException();
        }
        if ($d['kind'] === 'student' && $d['voided']) {
            $expected = $old;
            $expected['voided'] = true;
            $expected['result']['status'] = 'voided';
            if ($old['voided'] || LedgerSchema::hash($expected) !== LedgerSchema::hash($d)) {
                throw new \InvalidArgumentException(trans(
                    'A void must retain the original SAP facts and cannot void an already ' .
                    'voided assessment.'
                ));
            }
        }
        $keys = match ($d['kind']) {
            'policy' => ['kind', 'program', 'level', 'unit'],
            'schedule' => ['kind', 'program'],
            default => ['kind', 'student_id', 'person_id', 'pursuit_id', 'program', 'term'],
        };
        foreach ($keys as $key) {
            if (($old[$key] ?? null) !== $d[$key]) {
                throw new \InvalidArgumentException(trans(
                    'Keep the SAP record scope fixed; create a separate record for a different ' .
                    'scope.'
                ));
            }
        }
    }
}
