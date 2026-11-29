<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;

use function Codefy\Framework\Helpers\trans;

/** Reviewed academic-year applicability, separate from cumulative credit progression. */
final class SapAcademicYears
{
    public const array LENGTHS = ['one_or_less', 'over_one_through_two', 'over_two'];
    public const array STAGES = ['before_second_year_end', 'second_year_end_or_later', 'not_applicable'];

    public static function policy(array $policy): void
    {
        $rules = $policy['academic_years'];
        if (!is_array($rules)) {
            throw new \InvalidArgumentException();
        }
        LedgerSchema::keys($rules, ['program_length', 'second_year']);
        if (
            !in_array($rules['program_length'], self::LENGTHS, true) ||
            ($rules['program_length'] === 'one_or_less' && $policy['frequency'] !== 'payment_period')
        ) {
            throw new \InvalidArgumentException(trans(
                'Choose the reviewed program length; programs of one academic year or less ' .
                'require payment-period reviews.'
            ));
        }
        if ($rules['program_length'] !== 'over_two') {
            if ($rules['second_year'] !== null) {
                throw new \InvalidArgumentException();
            }
            return;
        }
        if (!is_array($rules['second_year'])) {
            throw new \InvalidArgumentException(trans('Publish a second-year qualitative standard for this program.'));
        }
        $s = $rules['second_year'];
        LedgerSchema::keys($s, ['basis', 'minimum_gpa_milli']);
        if (
            !in_array($s['basis'], ['c_equivalent', 'graduation_consistent'], true) ||
            !is_int($s['minimum_gpa_milli']) || $s['minimum_gpa_milli'] < 1 || $s['minimum_gpa_milli'] > 10000
        ) {
            throw new \InvalidArgumentException(trans(
                'Publish the institution’s numeric C-equivalent or graduation-consistent GPA threshold.'
            ));
        }
    }

    public static function review(array $policy, array $measures): void
    {
        if (!isset($policy['academic_years'])) {
            if (array_key_exists('academic_year_review', $measures)) {
                throw new \InvalidArgumentException();
            }
            return;
        }
        self::policy($policy);
        $r = $measures['academic_year_review'] ?? null;
        if (!is_array($r)) {
            throw new \InvalidArgumentException(trans('Record the academic-year stage and calendar review.'));
        }
        LedgerSchema::keys($r, ['stage', 'reference', 'calendar_reviewed']);
        SapRules::text($r['reference'], 100);
        $long = $policy['academic_years']['program_length'] === 'over_two';
        if (
            !in_array($r['stage'], self::STAGES, true) || $r['calendar_reviewed'] !== true ||
            ($long === ($r['stage'] === 'not_applicable'))
        ) {
            throw new \InvalidArgumentException(trans(
                'Verify the student’s actual academic-year stage and required evaluation calendar.'
            ));
        }
    }

    public static function result(array $policy, array $measures): ?array
    {
        self::review($policy, $measures);
        if (!isset($policy['academic_years'])) {
            return null;
        }
        $applies = $measures['academic_year_review']['stage'] === 'second_year_end_or_later';
        $minimum = $applies ? $policy['academic_years']['second_year']['minimum_gpa_milli'] : null;
        return ['program_length' => $policy['academic_years']['program_length'],
            'stage' => $measures['academic_year_review']['stage'], 'second_year_applies' => $applies,
            'minimum_gpa_milli' => $minimum, 'second_year_met' => !$applies || $measures['gpa_milli'] === null ?
                null : $measures['gpa_milli'] >= $minimum];
    }
}
