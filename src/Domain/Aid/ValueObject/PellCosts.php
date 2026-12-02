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
        'costs', 'reference', 'qualified', 'scope', 'method',
    ];

    private const array EDITIONS = [
        2027 => 'fsa-2027-2028-pell-coa-proration-2026-12-02',
        2026 => 'fsa-2026-2027-pell-coa-total-2026-11-30',
    ];

    /** Retain earlier publications when installing a newly reviewed edition. */
    private const array PUBLICATIONS = [
        2026 => ['fsa-2026-2027-pell-coa-total-2026-11-30' => [
            'rules_reviewed_on' => '2026-11-30',
            'references' => [
                'https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/' .
                    'ch3-pell-grant-enrollment-intensity-and-cost-attendance',
                'https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol3/' .
                    'ch2-cost-attendance-budget',
            ],
        ]],
        2027 => ['fsa-2027-2028-pell-coa-proration-2026-12-02' => [
            'rules_reviewed_on' => '2026-12-02',
            'scopes' => ['ordinary_at_least_half_time', PellLessThanHalfCosts::SCOPE],
            'methods' => [PellCostProration::TOTAL, PellCostProration::SEPARATE],
            'references' => [
                'https://www.ecfr.gov/current/title-34/section-668.3',
                'https://www.govinfo.gov/content/pkg/USCODE-2024-title20/html/' .
                    'USCODE-2024-title20-chap28-subchapIV-partF-sec1087ll.htm',
                'https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/' .
                    'ch3-pell-grant-enrollment-intensity-and-cost-attendance',
                'https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol3/' .
                    'ch2-cost-attendance-budget',
                'https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2027-2028/' .
                    'application-and-verification-guide/ch5-special-cases',
            ],
        ], 'fsa-2027-2028-pell-coa-living-limits-2026-12-02' => [
            'rules_reviewed_on' => '2026-12-02',
            'scopes' => ['ordinary_at_least_half_time', PellLessThanHalfCosts::SCOPE],
            'references' => [
                'https://www.ecfr.gov/current/title-34/section-668.3',
                'https://www.govinfo.gov/content/pkg/USCODE-2024-title20/html/' .
                    'USCODE-2024-title20-chap28-subchapIV-partF-sec1087ll.htm',
                'https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/' .
                    'ch3-pell-grant-enrollment-intensity-and-cost-attendance',
                'https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol3/' .
                    'ch2-cost-attendance-budget',
                'https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2027-2028/' .
                    'application-and-verification-guide/ch5-special-cases',
            ],
        ], 'fsa-2027-2028-pell-coa-total-2026-12-02' => [
            'rules_reviewed_on' => '2026-12-02',
            'references' => [
                'https://www.ecfr.gov/current/title-34/section-668.3',
                'https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/' .
                    'ch3-pell-grant-enrollment-intensity-and-cost-attendance',
                'https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol3/' .
                    'ch2-cost-attendance-budget',
                'https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2027-2028/' .
                    'application-and-verification-guide/ch5-special-cases',
            ],
        ]],
    ];

    public static function years(): array
    {
        return array_keys(self::EDITIONS);
    }

    public static function catalog(int $year): array
    {
        $edition = self::EDITIONS[$year] ?? throw new \InvalidArgumentException(trans(
            'No reviewed annual Pell cost rules exist for this award year.'
        ));
        return ['year' => $year, 'edition' => $edition, ...self::PUBLICATIONS[$year][$edition],
            'scopes' => self::PUBLICATIONS[$year][$edition]['scopes'] ?? ['ordinary_at_least_half_time'],
            'methods' => self::PUBLICATIONS[$year][$edition]['methods'] ?? [PellCostProration::TOTAL],
            'display_rounding' => 'half_up_cent', 'currency' => 'USD'];
    }

    public static function credits(#[\SensitiveParameter] string $value): int
    {
        if (preg_match('/^(0|[1-9][0-9]{0,2})(?:\.([0-9]{1,3}))?$/D', $value, $parts) !== 1) {
            throw new \InvalidArgumentException(trans('Enter credit hours with up to three decimal places.'));
        }
        return (int) $parts[1] * 1000 + (int) str_pad($parts[2] ?? '', 3, '0');
    }

    private static function inputs(#[\SensitiveParameter] array $input): void
    {
        LedgerSchema::keys($input, [...self::INPUTS,
            ...(($input['scope'] ?? null) === PellLessThanHalfCosts::SCOPE ? ['less_half'] : []),
            ...(($input['method'] ?? null) === PellCostProration::SEPARATE ? ['separate'] : [])]);
        if (
            !in_array($input['calendar'], ['semester', 'quarter'], true) ||
            $input['qualified'] !== true ||
            !in_array($input['scope'], ['ordinary_at_least_half_time', PellLessThanHalfCosts::SCOPE], true) ||
            !in_array($input['method'], [PellCostProration::TOTAL, PellCostProration::SEPARATE], true)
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
        if ($input['scope'] === 'ordinary_at_least_half_time' && $input['costs']['food'] < 1) {
            throw new \InvalidArgumentException(trans('Include the qualified ordinary food allowance.'));
        }
    }

    public static function calculate(#[\SensitiveParameter] array $input): array
    {
        self::inputs($input);
        $hours = BigRational::ofFraction($input['year_hours_milli'], $input['period_hours_milli']);
        $weeks = BigRational::ofFraction($input['year_weeks'], $input['period_weeks']);
        $comparison = $hours->compareTo($weeks);
        $multiplier = ($comparison <= 0 ? $hours : $weeks);
        $source = AttendanceCosts::total($input['costs']);
        $exact = $multiplier->multipliedBy($source);
        $proration = [
            'limiting_basis' => $comparison === 0 ? 'both' : ($comparison < 0 ? 'hours' : 'weeks'),
            'multiplier_numerator' => (string) $multiplier->getNumerator(),
            'multiplier_denominator' => (string) $multiplier->getDenominator(),
        ];
        if ($input['method'] === PellCostProration::SEPARATE) {
            $groups = PellCostProration::separate($input);
            $proration = ['groups' => $groups];
            $exact = BigRational::ofFraction(
                $groups['hours']['annual_numerator'],
                $groups['hours']['annual_denominator']
            )->plus(BigRational::ofFraction(
                $groups['weeks']['annual_numerator'],
                $groups['weeks']['annual_denominator']
            ));
        }
        if ($exact->compareTo(999999999) > 0) {
            throw new \InvalidArgumentException(trans('The annual cost exceeds the review limit.'));
        }
        $living = $input['scope'] === PellLessThanHalfCosts::SCOPE
        ? ['housing_food' => PellLessThanHalfCosts::calculate($input)] : [];
        return $living + $proration + [
            'source_total_minor' => $source,
            'annual_numerator' => (string) $exact->getNumerator(),
            'annual_denominator' => (string) $exact->getDenominator(),
            'annual_display_minor' => $exact->toScale(0, RoundingMode::HalfUp)->toInt(),
        ];
    }

    public static function create(#[\SensitiveParameter] array $input, int $year): array
    {
        $catalog = self::catalog($year);
        if (
            !in_array($input['scope'] ?? null, $catalog['scopes'], true) ||
            !in_array($input['method'] ?? null, $catalog['methods'], true)
        ) {
            throw new \InvalidArgumentException();
        }
        $rules = array_diff_key($catalog, ['year' => true, 'scopes' => true, 'methods' => true]);
        return $input + $rules + ['result' => self::calculate($input)];
    }

    public static function validate(#[\SensitiveParameter] array $review, #[\SensitiveParameter] array $general): void
    {
        $inputs = [...self::INPUTS,
            ...(($review['scope'] ?? null) === PellLessThanHalfCosts::SCOPE ? ['less_half'] : []),
            ...(($review['method'] ?? null) === PellCostProration::SEPARATE ? ['separate'] : [])];
        LedgerSchema::keys($review, [...$inputs, 'edition', 'rules_reviewed_on', 'references',
            'display_rounding', 'currency', 'result']);
        $input = array_intersect_key($review, array_flip($inputs));
        AttendanceCosts::text($review['edition'], 100);
        $publication = self::PUBLICATIONS[$general['year']][$review['edition']]
        ?? throw new \InvalidArgumentException();
        if (
            $review['scope'] === PellLessThanHalfCosts::SCOPE &&
            (!in_array($review['scope'], $publication['scopes'] ?? [], true) ||
                (($history = $review['less_half']['history']) !== null &&
                    ($history['observed_on'] > $general['reviewed_on'] ||
                        LedgerSchema::hash($history['period']) !== LedgerSchema::hash($general['period']))))
        ) {
            throw new \InvalidArgumentException();
        }
        $days = (int) new \DateTimeImmutable($general['period']['starts_on'])->diff(
            new \DateTimeImmutable($general['period']['ends_on'])
        )->days + 1;
        if (
            !in_array($review['method'], $publication['methods'] ?? [PellCostProration::TOTAL], true) ||
            $review['display_rounding'] !== 'half_up_cent' ||
            $review['currency'] !== 'USD' || $review['rules_reviewed_on'] !== $publication['rules_reviewed_on'] ||
            $review['references'] !== $publication['references'] ||
            $review['rules_reviewed_on'] > $general['reviewed_on'] ||
            $review['period_weeks'] > intdiv($days + 6, 7) + 1 ||
            LedgerSchema::hash($review['result']) !== LedgerSchema::hash(self::calculate($input))
        ) {
            throw new \InvalidArgumentException(trans(
                'Retain the exact qualified period and annual cost calculation.'
            ));
        }
    }

    public static function visible(#[\SensitiveParameter] array $review): array
    {
        return ['annual_display_minor' => $review['result']['annual_display_minor'], 'currency' => 'USD'];
    }
}
