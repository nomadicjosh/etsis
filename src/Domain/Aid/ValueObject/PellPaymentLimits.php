<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Domain\Finance\ValueObject\LedgerSchema;

use function Codefy\Framework\Helpers\trans;

/** A dated, qualified calculation; no funds reservation, payment or federal submission. */
final class PellPaymentLimits
{
    public const int PERCENT_SCALE = 10000000;
    public const array INPUTS = [
        'scope', 'annual_limit_percent', 'annual_used_units', 'year_round_qualified', 'rounding',
        'previous_periods', 'previous_paid_minor', 'current_paid_minor', 'reference', 'policy_reference', 'qualified',
    ];

    public static function percentage(string $value): int
    {
        if (preg_match('/^(0|[1-9][0-9]{0,2})(?:\.([0-9]{1,7}))?$/D', $value, $parts) !== 1) {
            throw new \InvalidArgumentException(trans(
                'Enter actual annual use with up to seven decimals; do not round.'
            ));
        }
        return (int) $parts[1] * self::PERCENT_SCALE + (int) str_pad($parts[2] ?? '', 7, '0');
    }

    public static function catalog(int $year): array
    {
        if ($year !== 2026) {
            throw new \InvalidArgumentException(trans('No reviewed Pell payment-limit rules exist for this year.'));
        }
        $base = 'https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/';
        return ['year' => $year, 'edition' => 'fsa-2026-2027-pell-limits-2026-11-30',
            'method' => 'settled_constant_formula_one', 'lifetime_limit_milli' => 600000,
            'references' => [$base . 'ch4-calculating-annual-awards-using-pell-grant-formulas',
                $base . 'ch6-transfer-students-and-remaining-eligibility',
                $base . 'ch8-pell-grant-lifetime-eligibility-used-leu']];
    }

    private static function positive(BigRational $amount): BigRational
    {
        return $amount->compareTo(0) < 0 ? BigRational::of(0) : $amount;
    }

    private static function rounded(BigRational $amount, int $unit): int
    {
        return $amount->dividedBy($unit)->toScale(0, RoundingMode::HalfUp)->toInt() * $unit;
    }

    public static function calculate(array $input, array $rules, array $pell): array
    {
        LedgerSchema::keys($input, self::INPUTS);
        foreach (
            ['annual_limit_percent', 'annual_used_units', 'previous_periods',
            'previous_paid_minor', 'current_paid_minor'] as $key
        ) {
            if (!is_int($input[$key])) {
                throw new \InvalidArgumentException();
            }
        }
        $limit = $input['annual_limit_percent'];
        $used = $input['annual_used_units'];
        $previous = $input['previous_periods'];
        $paid = $input['previous_paid_minor'];
        $currentPaid = $input['current_paid_minor'];
        $term = $pell['term_review'];
        $leu = $pell['leu_milli'];
        $unit = match ($input['rounding']) {
            'cents' => 1,
            'whole_dollars' => 100,
            default => throw new \InvalidArgumentException(),
        };
        $preceding = match ($term['term_role']) {
            'fall' => 0,
            'winter' => 1,
            'spring' => $term['result']['term_divisor'] - 1,
            default => throw new \InvalidArgumentException(),
        };
        if (
            $input['scope'] !== 'settled_constant_formula_one' || $input['qualified'] !== true ||
            !in_array($limit, [100, 150], true) || !is_bool($input['year_round_qualified']) ||
            $input['year_round_qualified'] !== ($limit === 150) ||
            $used < 0 || $used > $limit * self::PERCENT_SCALE ||
            $previous < 0 || $previous > $preceding ||
            $paid < 0 || $paid > 99999999 || $currentPaid < 0 || $currentPaid > 99999999 ||
            $paid % $unit !== 0 || $currentPaid % $unit !== 0 ||
            !is_int($leu) || $leu < 0 || $leu >= $rules['lifetime_limit_milli']
        ) {
            throw new \InvalidArgumentException(trans(
                'Qualify current annual/lifetime use and the supported settled payment sequence.'
            ));
        }
        AttendanceCosts::text($input['reference'], 200);
        AttendanceCosts::text($input['policy_reference'], 200);
        $scheduled = BigRational::ofFraction(
            $pell['scheduled_review']['result']['scheduled_numerator'],
            $pell['scheduled_review']['result']['scheduled_denominator']
        );
        $basis = BigRational::ofFraction($term['result']['term_numerator'], $term['result']['term_denominator']);
        $priorTarget = self::rounded($basis->multipliedBy($previous), $unit);
        $target = self::rounded($basis->multipliedBy($previous + 1), $unit);
        $roundedTerm = $target - $priorTarget;
        if ($paid !== $priorTarget || $currentPaid > $roundedTerm) {
            throw new \InvalidArgumentException(trans(
                'Reconcile prior payments with the unchanged basis and selected cumulative rounding policy.'
            ));
        }
        $annual = $scheduled->multipliedBy($limit * self::PERCENT_SCALE - $used)
            ->dividedBy(100 * self::PERCENT_SCALE);
        $lifetime = $scheduled->multipliedBy($rules['lifetime_limit_milli'] - $leu)->dividedBy(100000);
        $sequence = self::positive($scheduled->multipliedBy($limit)->dividedBy(100)->minus($paid + $currentPaid));
        $remaining = BigRational::of($roundedTerm - $currentPaid);
        $caps = ['term' => $remaining, 'annual' => $annual, 'lifetime' => $lifetime, 'sequence' => $sequence];
        $maximum = $remaining;
        foreach ($caps as $cap) {
            if ($cap->compareTo($maximum) < 0) {
                $maximum = $cap;
            }
        }
        $binding = [];
        foreach ($caps as $key => $cap) {
            if ($cap->compareTo($maximum) === 0) {
                $binding[] = $key;
            }
        }
        return ['prior_target_minor' => $priorTarget, 'cumulative_target_minor' => $target,
            'rounded_term_minor' => $roundedTerm, 'remaining_term_minor' => $remaining->toInt(),
            'annual_remaining_numerator' => (string) $annual->getNumerator(),
            'annual_remaining_denominator' => (string) $annual->getDenominator(),
            'lifetime_remaining_numerator' => (string) $lifetime->getNumerator(),
            'lifetime_remaining_denominator' => (string) $lifetime->getDenominator(),
            'sequence_remaining_numerator' => (string) $sequence->getNumerator(),
            'sequence_remaining_denominator' => (string) $sequence->getDenominator(),
            'maximum_numerator' => (string) $maximum->getNumerator(),
            'maximum_denominator' => (string) $maximum->getDenominator(),
            'binding' => $binding, 'quantum_minor' => $unit,
            'additional_minor' => $maximum->dividedBy($unit)->toScale(0, RoundingMode::Floor)->toInt() * $unit];
    }

    public static function create(array $input, array $definition): array
    {
        $pell = $definition['pell_review'];
        if (($pell['term_review'] ?? null) === null || ($pell['scheduled_review'] ?? null) === null) {
            throw new \InvalidArgumentException(trans('Include the qualified Pell term calculation first.'));
        }
        $rules = self::catalog($definition['year']);
        return $input + ['rules' => $rules, 'result' => self::calculate($input, $rules, $pell)];
    }

    public static function validate(array $review, array $general): void
    {
        LedgerSchema::keys($review, [...self::INPUTS, 'rules', 'result']);
        $rules = $review['rules'];
        LedgerSchema::keys($rules, ['year', 'edition', 'method', 'lifetime_limit_milli', 'references']);
        AttendanceCosts::text($rules['edition'], 100);
        if (
            !is_array($rules['references']) || !array_is_list($rules['references']) || count($rules['references']) !== 3
        ) {
            throw new \InvalidArgumentException();
        }
        foreach ($rules['references'] as $reference) {
            AttendanceCosts::text($reference, 300);
        }
        $pell = $general['pell_review'];
        if (
            $rules['year'] !== $general['year'] || $rules['method'] !== 'settled_constant_formula_one' ||
            $rules['lifetime_limit_milli'] !== 600000 ||
            ($pell['term_review'] ?? null) === null || ($pell['scheduled_review'] ?? null) === null ||
            $pell['findings']['pell_lifetime']['reviewed_on'] !== $general['reviewed_on'] ||
            LedgerSchema::hash($review['result']) !== LedgerSchema::hash(self::calculate(
                array_intersect_key($review, array_flip(self::INPUTS)),
                $rules,
                $pell
            ))
        ) {
            throw new \InvalidArgumentException(trans(
                'Use a same-day COD lifetime review and retain the exact qualified payment-limit calculation.'
            ));
        }
    }

    public static function visible(array $review): array
    {
        return ['additional_minor' => $review['result']['additional_minor'], 'currency' => 'USD'];
    }
}
