<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Domain\Finance\ValueObject\LedgerSchema;

use function Codefy\Framework\Helpers\trans;

/** Full-time Scheduled Award basis only; period, annual usage and lifetime payment limits remain separate. */
final class PellScheduledAward
{
    public static function catalog(int $year): array
    {
        if ($year !== 2026) {
            throw new \InvalidArgumentException(trans('No reviewed Scheduled Award rules exist for this award year.'));
        }
        return ['year' => 2026, 'edition' => 'gen-26-01-scheduled-2026-11-30',
            'maximum_minor' => 739500, 'minimum_minor' => 74000,
            'reference' => 'https://fsapartners.ed.gov/knowledge-center/library/dear-colleague-letters/' .
                '2026-01-30/2026-27-federal-pell-grant-maximum-and-minimum-award-amounts'];
    }

    public static function source(array $transaction): ?array
    {
        return isset($transaction['pell']) ? ['sai' => $transaction['sai'], 'pell' => $transaction['pell']] : null;
    }

    public static function validateInputs(array $rules, array $source): void
    {
        LedgerSchema::keys($rules, ['year', 'edition', 'maximum_minor', 'minimum_minor', 'reference']);
        AttendanceCosts::text($rules['edition'], 100);
        AttendanceCosts::text($rules['reference'], 300);
        $maximum = $rules['maximum_minor'];
        $minimum = $rules['minimum_minor'];
        if (
            !is_int($rules['year']) || $rules['year'] < 2000 || $rules['year'] > 2200 ||
            !is_int($maximum) || !is_int($minimum) || $minimum < 500 || $maximum < $minimum ||
            $maximum > 99999900 || $maximum % 500 !== 0 || $minimum % 500 !== 0
        ) {
            throw new \InvalidArgumentException();
        }
        LedgerSchema::keys($source, ['sai', 'pell']);
        IsirSchema::pell($source['pell'], $rules['year']);
        $sai = $source['sai'];
        $flags = $source['pell'];
        if (
            !is_int($sai) || $sai < -1500 || $sai > 999999 ||
            $flags['version'] !== '1'
        ) {
            throw new \InvalidArgumentException(trans(
                'Use a current-format ISIR with an actual numeric SAI and observed Pell indicators.'
            ));
        }
    }

    public static function annualBasis(array $rules, array $source): array
    {
        self::validateInputs($rules, $source);
        $flags = $source['pell'];
        $sai = $source['sai'];
        $maximum = $rules['maximum_minor'];
        $minimum = $rules['minimum_minor'];
        if ($flags['eligible'] !== 'Y') {
            throw new \InvalidArgumentException(trans('Use an eligible ISIR for an initial Scheduled Award.'));
        }
        $special = in_array($flags['iasg'], ['1', '2'], true) || in_array($flags['cfh'], ['1', '2'], true);
        if (!$special && $sai * 100 >= $maximum * 2) {
            throw new \InvalidArgumentException(trans(
                'The recorded SAI reaches the applicable Pell eligibility ceiling.'
            ));
        }
        $candidate = max(0, $maximum - max(0, $sai) * 100);
        if ($special || $flags['maximum'] !== '' || $sai <= 0) {
            $route = $special ? 'special' : 'maximum';
            $basis = $maximum;
        } elseif ($candidate >= $minimum) {
            $route = 'calculated';
            $basis = intdiv($candidate + 250, 500) * 500;
        } elseif ($flags['minimum'] !== '') {
            $route = 'minimum';
            $basis = $minimum;
        } else {
            throw new \InvalidArgumentException(trans(
                'The retained indicators and SAI do not support a Scheduled Award.'
            ));
        }
        return ['route' => $route, 'basis_minor' => $basis];
    }

    public static function calculate(array $rules, array $source, array $cost): array
    {
        $annual = self::annualBasis($rules, $source);
        $route = $annual['route'];
        $basis = $annual['basis_minor'];
        $coa = BigRational::ofFraction($cost['result']['annual_numerator'], $cost['result']['annual_denominator']);
        $amount = $coa->compareTo($basis) < 0 ? $coa : BigRational::of($basis);
        return ['route' => $route, 'basis_minor' => $basis, 'coa_limited' => $coa->compareTo($basis) < 0,
            'scheduled_numerator' => (string) $amount->getNumerator(),
            'scheduled_denominator' => (string) $amount->getDenominator(),
            'scheduled_display_minor' => $amount->toScale(0, RoundingMode::HalfUp)->toInt()];
    }

    public static function create(array $input, array $definition, ?array $source): array
    {
        LedgerSchema::keys($input, ['qualified']);
        if ($source === null) {
            throw new \InvalidArgumentException(trans('The retained ISIR has no reviewed Pell processing indicators.'));
        }
        $cost = $definition['pell_review']['cost_review'] ?? null;
        if ($cost === null) {
            throw new \InvalidArgumentException(trans('Include the qualified annual Pell cost calculation first.'));
        }
        $rules = self::catalog($definition['year']);
        return ['rules' => $rules, 'source' => $source, 'qualified' => $input['qualified'],
            'result' => self::calculate($rules, $source, $cost)];
    }

    public static function validate(array $review, array $general): void
    {
        LedgerSchema::keys($review, ['rules', 'source', 'qualified', 'result']);
        $pell = $general['pell_review'];
        if (($pell['cost_review'] ?? null) === null) {
            throw new \InvalidArgumentException(trans('Retain the qualified annual Pell cost calculation.'));
        }
        $annual = $pell['recalculation']['annual_outcome'] ?? null;
        $expected = $annual === null ? self::calculate($review['rules'], $review['source'], $pell['cost_review'])
        : PellAnnualOutcome::scheduled($annual, $review['rules'], $review['source'], $pell['cost_review']);
        if (
            $review['qualified'] !== true || $review['rules']['year'] !== $general['year'] ||
            ($pell['cost_review'] ?? null) === null ||
            (!$general['voided'] && ($pell['outcome'] !== 'clear' || $general['outcome'] !== 'clear')) ||
            LedgerSchema::hash($review['result']) !== LedgerSchema::hash($expected)
        ) {
            throw new \InvalidArgumentException(trans(
                'Retain a qualified clear review and exact Scheduled Award basis.'
            ));
        }
    }

    public static function visible(array $review): array
    {
        return ['scheduled_display_minor' => $review['result']['scheduled_display_minor'], 'currency' => 'USD'];
    }
}
