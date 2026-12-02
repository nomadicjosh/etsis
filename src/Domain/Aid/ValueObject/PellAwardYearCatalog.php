<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** Installed annual capabilities; institutional preparation never qualifies unpublished or unreviewed rules. */
final class PellAwardYearCatalog
{
    public const int TARGET_YEAR = 2027;

    public static function years(): array
    {
        return [2027, 2026];
    }

    public static function forYear(int $year): array
    {
        if (!in_array($year, self::years(), true)) {
            throw new InvalidArgumentException(trans('No reviewed Pell setup is installed for this award year.'));
        }
        $amounts = $year === 2026 ? PellScheduledAward::catalog($year) : null;
        return ['year' => $year, 'reviewed_on' => '2026-12-02', 'setup_available' => true,
            'isir_intake_available' => true, 'pell_indicators_available' => true,
            'general_review_available' => in_array($year, EligibilityRules::years(), true),
            'pell_review_available' => in_array($year, PellReview::years(), true),
            'cost_review_available' => in_array($year, PellCosts::years(), true),
            'authorizations_available' => $year === 2026,
            'calculations_available' => $year === 2026, 'federal_exchange_available' => $year === 2026,
            'maximum_minor' => $amounts['maximum_minor'] ?? null,
            'minimum_minor' => $amounts['minimum_minor'] ?? null,
            'isir_version' => $year === 2027 ? '1.0' : '1',
            'sources' => $year === 2027 ? [
                ['kind' => 'eligibility_guide', 'edition' => '2027-2028-sai-pell-guide-v1-june-2026',
                    'url' => 'https://fsapartners.ed.gov/sites/default/files/2026-06/' .
                        '2728StudentAidIndexSAIandPellGrantEligibilityGuide.pdf'],
                ['kind' => 'isir_layout', 'edition' => '2027-2028-fsg-volume-4a-september-2026',
                    'url' => 'https://fsapartners.ed.gov/sites/default/files/2026-05/2728FSGVol4ARecordLayouts.pdf'],
            ] : [['kind' => 'award_amounts', 'edition' => $amounts['edition'], 'url' => $amounts['reference']]]];
    }

    public static function requireAuthorization(int $year): void
    {
        if (!self::forYear($year)['authorizations_available']) {
            throw new InvalidArgumentException(trans(
                'Institutional setup can be saved disabled. Qualify this year’s eligibility, award amounts, ' .
                    'payment-period rules and federal exchange before enabling Pell authorizations.'
            ));
        }
    }
}
