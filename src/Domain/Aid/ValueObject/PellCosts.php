<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Domain\Finance\ValueObject\LedgerSchema;

use function Codefy\Framework\Helpers\trans;

/** Exact full-time/full-year normalization, separate from award and payment calculations. */
final class PellCosts
{
    public const array INPUTS = [
        'calendar', 'year_hours_milli', 'period_hours_milli', 'year_weeks', 'period_weeks',
        'costs', 'reference', 'qualified', 'scope',
    ];

    public static function credits(string $value): int
    {
        if (preg_match('/^(0|[1-9][0-9]{0,2})(?:\.([0-9]{1,3}))?$/D', $value, $parts) !== 1) {
            throw new \InvalidArgumentException(trans('Enter credit hours with up to three decimal places.'));
        }
        return (int) $parts[1] * 1000 + (int) str_pad($parts[2] ?? '', 3, '0');
    }

    private static function inputs(array $input): void
    {
        LedgerSchema::keys($input, self::INPUTS);
        if (
            !in_array($input['calendar'], ['semester', 'quarter'], true) ||
            $input['qualified'] !== true || $input['scope'] !== 'ordinary_at_least_half_time'
        ) {
            throw new \InvalidArgumentException(trans(
                'Qualify the supported ordinary semester or quarter cost scope.'
            ));
        }
        $minimum = $input['calendar'] === 'semester' ? 24000 : 36000;
        $maximumWeeks = $input['calendar'] === 'semester' ? 21 : 13;
        foreach (['year_hours_milli', 'period_hours_milli', 'year_weeks', 'period_weeks'] as $key) {
            if (!is_int($input[$key])) {
                throw new \InvalidArgumentException();
            }
        }
        if (
            $input['year_hours_milli'] < $minimum || $input['year_hours_milli'] > 600000 ||
            $input['period_hours_milli'] < 12000 || $input['period_hours_milli'] > 600000 ||
            $input['year_weeks'] < 30 || $input['year_weeks'] > 104 ||
            $input['period_weeks'] < 1 || $input['period_weeks'] > $maximumWeeks
        ) {
            throw new \InvalidArgumentException(trans('Use valid full-time hours and reviewed instructional weeks.'));
        }
        AttendanceCosts::text($input['reference'], 200);
        AttendanceCosts::total($input['costs']);
        if ($input['costs']['food'] < 1) {
            throw new \InvalidArgumentException(trans('Include the qualified ordinary food allowance.'));
        }
    }

    public static function calculate(array $input): array
    {
        self::inputs($input);
        $hours = BigRational::ofFraction($input['year_hours_milli'], $input['period_hours_milli']);
        $weeks = BigRational::ofFraction($input['year_weeks'], $input['period_weeks']);
        $comparison = $hours->compareTo($weeks);
        $multiplier = ($comparison <= 0 ? $hours : $weeks);
        $source = AttendanceCosts::total($input['costs']);
        $exact = $multiplier->multipliedBy($source);
        if ($exact->compareTo(999999999) > 0) {
            throw new \InvalidArgumentException(trans('The annual cost exceeds the review limit.'));
        }
        return [
            'source_total_minor' => $source,
            'limiting_basis' => $comparison === 0 ? 'both' : ($comparison < 0 ? 'hours' : 'weeks'),
            'multiplier_numerator' => (string) $multiplier->getNumerator(),
            'multiplier_denominator' => (string) $multiplier->getDenominator(),
            'annual_numerator' => (string) $exact->getNumerator(),
            'annual_denominator' => (string) $exact->getDenominator(),
            'annual_display_minor' => $exact->toScale(0, RoundingMode::HalfUp)->toInt(),
        ];
    }

    public static function create(array $input, int $year): array
    {
        if ($year !== 2026) {
            throw new \InvalidArgumentException(trans('No reviewed annual Pell cost rules exist for this award year.'));
        }
        return $input + [
            'edition' => 'fsa-2026-2027-pell-coa-total-2026-11-30',
            'method' => 'total_lesser_fraction', 'display_rounding' => 'half_up_cent',
            'currency' => 'USD',
            'result' => self::calculate($input),
        ];
    }

    public static function validate(array $review, array $general): void
    {
        LedgerSchema::keys($review, [...self::INPUTS, 'edition', 'method', 'display_rounding', 'currency', 'result']);
        $input = array_intersect_key($review, array_flip(self::INPUTS));
        AttendanceCosts::text($review['edition'], 100);
        $days = (int) (new \DateTimeImmutable($general['period']['starts_on']))->diff(
            new \DateTimeImmutable($general['period']['ends_on'])
        )->days + 1;
        if (
            $review['method'] !== 'total_lesser_fraction' || $review['display_rounding'] !== 'half_up_cent' ||
            $review['currency'] !== 'USD' ||
            $review['period_weeks'] > intdiv($days + 6, 7) + 1 ||
            LedgerSchema::hash($review['result']) !== LedgerSchema::hash(self::calculate($input))
        ) {
            throw new \InvalidArgumentException(trans(
                'Retain the exact qualified period and annual cost calculation.'
            ));
        }
    }

    public static function visible(array $review): array
    {
        return ['annual_display_minor' => $review['result']['annual_display_minor'], 'currency' => 'USD'];
    }
}
