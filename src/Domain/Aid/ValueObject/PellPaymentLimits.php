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
        'prior_reviews',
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

    public static function catalog(int $year, string $scope = 'settled_constant_formula_one'): array
    {
        if ($year !== 2026 || !in_array($scope, ['settled_constant_formula_one', PellPriorTerms::SCOPE], true)) {
            throw new \InvalidArgumentException(trans('No reviewed Pell payment-limit rules exist for this year.'));
        }
        $base = 'https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/';
        return ['year' => $year, 'edition' => $scope === PellPriorTerms::SCOPE
            ? 'fsa-2026-2027-pell-prior-terms-2026-11-30' : 'fsa-2026-2027-pell-limits-2026-11-30',
            'method' => $scope, 'lifetime_limit_milli' => 600000,
            'references' => [$base . 'ch4-calculating-annual-awards-using-pell-grant-formulas',
                $base . 'ch6-transfer-students-and-remaining-eligibility',
                $base . 'ch8-pell-grant-lifetime-eligibility-used-leu',
                ...($scope === PellPriorTerms::SCOPE
                    ? [$base . 'ch7-initial-calculations-recalculations-and-overawards'] : [])]];
    }

    private static function positive(BigRational $amount): BigRational
    {
        return $amount->compareTo(0) < 0 ? BigRational::of(0) : $amount;
    }

    private static function rounded(BigRational $amount, int $unit): int
    {
        return $amount->dividedBy($unit)->toScale(0, RoundingMode::HalfUp)->toInt() * $unit;
    }

    private static function signature(array $basis): string
    {
        return LedgerSchema::hash([(string) PellPriorTerms::amount($basis, 'scheduled'),
            (string) PellPriorTerms::amount($basis, 'term'), $basis['intensity_percent'], $basis['term_divisor'],
            $basis['calendar'], $basis['scheduled_edition'], $basis['term_edition']]);
    }

    private static function reconciliation(array $prior, array $pell, int $unit): array
    {
        if (!array_is_list($prior) || count($prior) > 2) {
            throw new \InvalidArgumentException();
        }
        $chain = $resets = $paid = 0;
        $signature = null;
        $used = BigRational::of(0);
        foreach ($prior as $source) {
            if (
                !is_int($source['paid_minor']) || $source['paid_minor'] < 0 || $source['paid_minor'] > 99999999 ||
                $source['paid_minor'] % $unit !== 0
            ) {
                throw new \InvalidArgumentException();
            }
            $next = self::signature($source);
            if ($signature !== null && $next !== $signature) {
                $chain = 0;
                ++$resets;
            }
            $basis = PellPriorTerms::amount($source, 'term');
            $expected = self::rounded($basis->multipliedBy($chain + 1), $unit)
            - self::rounded($basis->multipliedBy($chain), $unit);
            if ($source['paid_minor'] > $expected) {
                throw new \InvalidArgumentException(trans(
                    'Reconcile prior payments above the selected cumulative target first.'
                ));
            }
            if ($source['paid_minor'] === $expected) {
                ++$chain;
            } else {
                $chain = 0;
                ++$resets;
            }
            $used = $used->plus(BigRational::of($source['paid_minor'])
                ->dividedBy(PellPriorTerms::amount($source, 'scheduled')));
            $paid += $source['paid_minor'];
            $signature = $next;
        }
        $current = PellPriorTerms::basis($pell);
        if ($signature !== null && self::signature($current) !== $signature) {
            $chain = 0;
            ++$resets;
        }
        $basis = PellPriorTerms::amount($current, 'term');
        $before = self::rounded($basis->multipliedBy($chain), $unit);
        $target = self::rounded($basis->multipliedBy($chain + 1), $unit);
        return ['count' => count($prior), 'paid' => $paid, 'chain' => $chain, 'resets' => $resets,
            'used' => $used, 'before' => $before, 'target' => $target];
    }

    public static function calculate(array $input, array $rules, array $pell): array
    {
        $scheduled = $pell['scheduled_review']['result'];
        if (
            BigRational::ofFraction($scheduled['scheduled_numerator'], $scheduled['scheduled_denominator'])
            ->compareTo(0) <= 0
        ) {
            throw new \InvalidArgumentException(trans(
                'A no-award calculation cannot authorize an additional-payment ceiling. ' .
                'Reconcile actual payments first.'
            ));
        }
        LedgerSchema::keys($input, [...array_diff(self::INPUTS, ['prior_reviews']),
            ...(array_key_exists('prior_reviews', $input) ? ['prior_reviews'] : [])]);
        $linked = $input['scope'] === PellPriorTerms::SCOPE;
        foreach (
            ['annual_limit_percent', 'annual_used_units', 'current_paid_minor',
            ...($linked ? [] : ['previous_periods', 'previous_paid_minor'])] as $key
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
        $reconciliation = null;
        if ($linked) {
            if ($previous !== null || $paid !== null || !is_array($input['prior_reviews'] ?? null)) {
                throw new \InvalidArgumentException();
            }
            $reconciliation = self::reconciliation($input['prior_reviews'], $pell, $unit);
            $previous = $reconciliation['count'];
            $paid = $reconciliation['paid'];
        } elseif (($input['prior_reviews'] ?? null) !== null) {
            throw new \InvalidArgumentException();
        }
        $preceding = match ($term['term_role']) {
            'fall' => 0,
            'winter' => 1,
            'spring' => $term['result']['term_divisor'] - 1,
            default => throw new \InvalidArgumentException(),
        };
        if (
            !in_array($input['scope'], ['settled_constant_formula_one', PellPriorTerms::SCOPE], true) ||
            $rules['method'] !== $input['scope'] || $input['qualified'] !== true ||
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
        $priorTarget = $reconciliation['before'] ?? self::rounded($basis->multipliedBy($previous), $unit);
        $target = $reconciliation['target'] ?? self::rounded($basis->multipliedBy($previous + 1), $unit);
        $roundedTerm = $target - $priorTarget;
        if ((!$linked && $paid !== $priorTarget) || $currentPaid > $roundedTerm) {
            throw new \InvalidArgumentException(trans(
                'Reconcile prior payments with the unchanged basis and selected cumulative rounding policy.'
            ));
        }
        $annual = $scheduled->multipliedBy($limit * self::PERCENT_SCALE - $used)
            ->dividedBy(100 * self::PERCENT_SCALE);
        $lifetime = $scheduled->multipliedBy($rules['lifetime_limit_milli'] - $leu)->dividedBy(100000);
        $sequence = $linked ? self::positive($scheduled->multipliedBy(BigRational::ofFraction($limit, 100)
            ->minus($reconciliation['used'])->minus(BigRational::of($currentPaid)->dividedBy($scheduled))))
        : self::positive($scheduled->multipliedBy($limit)->dividedBy(100)->minus($paid + $currentPaid));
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
            'additional_minor' => $maximum->dividedBy($unit)->toScale(0, RoundingMode::Floor)->toInt() * $unit,
            ...($linked ? ['prior_observed_minor' => $paid, 'prior_periods' => $previous,
                'rounding_chain_periods' => $reconciliation['chain'],
                'rounding_resets' => $reconciliation['resets']] : [])];
    }

    public static function create(array $input, array $definition): array
    {
        LedgerSchema::keys($input, self::INPUTS);
        $pell = $definition['pell_review'];
        if (($pell['term_review'] ?? null) === null || ($pell['scheduled_review'] ?? null) === null) {
            throw new \InvalidArgumentException(trans('Include the qualified Pell term calculation first.'));
        }
        $rules = self::catalog($definition['year'], $input['scope']);
        return $input + ['rules' => $rules, 'result' => self::calculate($input, $rules, $pell)];
    }

    public static function validate(array $review, array $general): void
    {
        LedgerSchema::keys($review, [...array_diff(self::INPUTS, ['prior_reviews']), 'rules', 'result',
            ...(array_key_exists('prior_reviews', $review) ? ['prior_reviews'] : [])]);
        $rules = $review['rules'];
        LedgerSchema::keys($rules, ['year', 'edition', 'method', 'lifetime_limit_milli', 'references']);
        AttendanceCosts::text($rules['edition'], 100);
        if (
            !is_array($rules['references']) || !array_is_list($rules['references']) ||
            count($rules['references']) !== ($rules['method'] === PellPriorTerms::SCOPE ? 4 : 3)
        ) {
            throw new \InvalidArgumentException();
        }
        foreach ($rules['references'] as $reference) {
            AttendanceCosts::text($reference, 300);
        }
        $pell = $general['pell_review'];
        if (($review['prior_reviews'] ?? null) !== null) {
            PellPriorTerms::validate($review['prior_reviews'], $general);
        }
        if (
            $rules['year'] !== $general['year'] || $rules['method'] !== $review['scope'] ||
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
