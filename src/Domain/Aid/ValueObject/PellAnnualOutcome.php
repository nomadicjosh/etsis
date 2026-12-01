<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;

use function Codefy\Framework\Helpers\trans;

/** Supported financial no-award findings for later annual-input recalculations, never missing-data defaults. */
final class PellAnnualOutcome
{
    public static function catalog(int $year): array
    {
        if ($year !== 2026) {
            throw new \InvalidArgumentException(trans('No reviewed annual Pell outcome rules exist for this year.'));
        }
        return ['year' => 2026, 'edition' => 'fsa-2026-2027-pell-outcomes-2026-12-01',
            'reviewed_on' => '2026-12-01', 'method' => 'reviewed_annual_financial_outcome',
            'reference' => 'https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/' .
                'ch2-calculating-pell-grants'];
    }

    public static function calculate(array $rules, array $scheduledRules, array $source): array
    {
        LedgerSchema::keys($rules, ['year', 'edition', 'reviewed_on', 'method', 'reference']);
        AttendanceCosts::text($rules['edition'], 100);
        AttendanceCosts::text($rules['reference'], 300);
        EligibilityRules::date($rules['reviewed_on']);
        PellScheduledAward::validateInputs($scheduledRules, $source);
        if ($rules['year'] !== $scheduledRules['year'] || $rules['method'] !== 'reviewed_annual_financial_outcome') {
            throw new \InvalidArgumentException();
        }
        $flags = $source['pell'];
        if ($flags['eligible'] === 'Y') {
            // Preserve all existing positive-award gates; contradictory Y inputs are not converted to zero.
            PellScheduledAward::annualBasis($scheduledRules, $source);
            return ['status' => 'award', 'reason' => null];
        }
        $special = in_array($flags['iasg'], ['1', '2'], true) || in_array($flags['cfh'], ['1', '2'], true);
        $sai = $source['sai'];
        if (!$special && $sai * 100 >= $scheduledRules['maximum_minor'] * 2) {
            return ['status' => 'no_award', 'reason' => 'sai_ceiling'];
        }
        if (
            !$special && $flags['maximum'] === '' && $flags['minimum'] === '' &&
            $scheduledRules['maximum_minor'] - max(0, $sai) * 100 < $scheduledRules['minimum_minor']
        ) {
            return ['status' => 'no_award', 'reason' => 'below_minimum'];
        }
        throw new \InvalidArgumentException(trans(
            'The blank Pell eligibility flag does not support a reviewed financial no-award route. ' .
            'Resolve the source or reassess the original eligibility evidence.'
        ));
    }

    public static function create(int $year, array $scheduledRules, array $source): array
    {
        $rules = self::catalog($year);
        return ['rules' => $rules, 'result' => self::calculate($rules, $scheduledRules, $source)];
    }

    public static function scheduled(array $review, array $scheduledRules, array $source, array $cost): array
    {
        LedgerSchema::keys($review, ['rules', 'result']);
        $expected = self::calculate($review['rules'], $scheduledRules, $source);
        if (LedgerSchema::hash($expected) !== LedgerSchema::hash($review['result'])) {
            throw new \InvalidArgumentException(trans('Retain the actual reviewed annual Pell outcome.'));
        }
        if ($expected['status'] === 'award') {
            return PellScheduledAward::calculate($scheduledRules, $source, $cost);
        }
        return ['route' => 'no_award', 'basis_minor' => 0, 'coa_limited' => false,
            'scheduled_numerator' => '0', 'scheduled_denominator' => '1', 'scheduled_display_minor' => 0];
    }
}
