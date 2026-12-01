<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Domain\Finance\ValueObject\LedgerSchema;

use function Codefy\Framework\Helpers\trans;

/** Qualified traditional Formula 1 basis before annual/lifetime limits or payment authorization. */
final class PellTermAward
{
    public const array INPUTS = [
        'scope', 'term_role', 'fall_spring_weeks', 'full_time_credits_milli', 'enrolled_credits_milli',
        'evidence_on', 'reference', 'qualified',
    ];

    public static function catalog(int $year): array
    {
        if ($year !== 2026) {
            throw new \InvalidArgumentException(trans('No reviewed Pell term calculation rules exist for this year.'));
        }
        return ['year' => $year, 'edition' => 'fsa-2026-2027-pell-formula-one-2026-11-30',
            'method' => 'traditional_formula_one', 'intensity_rounding' => 'half_up_whole_percent',
            'display_rounding' => 'half_up_cent',
            'reference' => 'https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/' .
                'ch4-calculating-annual-awards-using-pell-grant-formulas'];
    }

    public static function calculate(array $input, array $scheduled, array $cost): array
    {
        LedgerSchema::keys($input, self::INPUTS);
        foreach (['fall_spring_weeks', 'full_time_credits_milli', 'enrolled_credits_milli'] as $key) {
            if (!is_int($input[$key])) {
                throw new \InvalidArgumentException();
            }
        }
        $calendar = $cost['calendar'];
        $divisor = match ($calendar) {
            'semester' => 2,
            'quarter' => 3,
            default => throw new \InvalidArgumentException(),
        };
        $fullTime = $input['full_time_credits_milli'];
        $enrolled = $input['enrolled_credits_milli'];
        $roles = $calendar === 'semester' ? ['fall', 'spring'] : ['fall', 'winter', 'spring'];
        if (
            $input['scope'] !== 'traditional_formula_one' || $input['qualified'] !== true ||
            !in_array($input['term_role'], $roles, true) ||
            $input['fall_spring_weeks'] < 30 || $input['fall_spring_weeks'] > ($calendar === 'semester' ? 42 : 39) ||
            $input['fall_spring_weeks'] < $cost['period_weeks'] ||
            $fullTime < 12000 || $fullTime > 600000 || $fullTime > $cost['period_hours_milli'] ||
            $enrolled < 1 || $enrolled > 600000 || $enrolled * 2 < $fullTime ||
            $cost['scope'] !== 'ordinary_at_least_half_time'
        ) {
            throw new \InvalidArgumentException(trans(
                'Qualify an ordinary traditional Formula 1 term with at least half-time eligible credits.'
            ));
        }
        EligibilityRules::date($input['evidence_on']);
        AttendanceCosts::text($input['reference'], 200);
        $percent = min(100, BigRational::ofFraction($enrolled * 100, $fullTime)
            ->toScale(0, RoundingMode::HalfUp)->toInt());
        $basis = BigRational::ofFraction(
            $scheduled['result']['scheduled_numerator'],
            $scheduled['result']['scheduled_denominator']
        );
        $annual = $basis->multipliedBy($percent)->dividedBy(100);
        $term = $annual->dividedBy($divisor);
        return ['intensity_percent' => $percent, 'term_divisor' => $divisor,
            'annual_numerator' => (string) $annual->getNumerator(),
            'annual_denominator' => (string) $annual->getDenominator(),
            'annual_display_minor' => $annual->toScale(0, RoundingMode::HalfUp)->toInt(),
            'term_numerator' => (string) $term->getNumerator(),
            'term_denominator' => (string) $term->getDenominator(),
            'term_display_minor' => $term->toScale(0, RoundingMode::HalfUp)->toInt()];
    }

    public static function create(array $input, array $definition): array
    {
        $pell = $definition['pell_review'];
        if (($pell['scheduled_review'] ?? null) === null || ($pell['cost_review'] ?? null) === null) {
            throw new \InvalidArgumentException(trans('Include the qualified Scheduled Award and annual costs first.'));
        }
        return $input + ['rules' => self::catalog($definition['year']),
            'result' => self::calculate($input, $pell['scheduled_review'], $pell['cost_review'])];
    }

    public static function validate(array $review, array $general): void
    {
        LedgerSchema::keys($review, [...self::INPUTS, 'rules', 'result']);
        $rules = $review['rules'];
        LedgerSchema::keys($rules, [
            'year', 'edition', 'method', 'intensity_rounding', 'display_rounding', 'reference',
        ]);
        AttendanceCosts::text($rules['edition'], 100);
        AttendanceCosts::text($rules['reference'], 300);
        $pell = $general['pell_review'];
        if (
            $rules['year'] !== $general['year'] || $rules['method'] !== 'traditional_formula_one' ||
            $rules['intensity_rounding'] !== 'half_up_whole_percent' ||
            $rules['display_rounding'] !== 'half_up_cent' ||
            ($pell['scheduled_review'] ?? null) === null || ($pell['cost_review'] ?? null) === null ||
            $review['evidence_on'] > $general['reviewed_on'] ||
            $review['evidence_on'] > $general['period']['ends_on'] ||
            LedgerSchema::hash($review['result']) !== LedgerSchema::hash(self::calculate(
                array_intersect_key($review, array_flip(self::INPUTS)),
                $pell['scheduled_review'],
                $pell['cost_review']
            ))
        ) {
            throw new \InvalidArgumentException(trans('Retain the qualified evidence date and exact Pell term basis.'));
        }
    }

    public static function visible(array $review): array
    {
        return ['annual_display_minor' => $review['result']['annual_display_minor'],
            'term_display_minor' => $review['result']['term_display_minor'], 'currency' => 'USD'];
    }
}
