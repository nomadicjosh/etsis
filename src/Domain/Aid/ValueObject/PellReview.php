<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;

use function Codefy\Framework\Helpers\trans;

/** Qualified external Pell findings; no award or disbursement authority. */
final class PellReview
{
    public const array CHECKS = [
        'pell_program', 'pell_isir', 'pell_enrollment', 'pell_costs',
        'pell_lifetime', 'pell_coordination', 'pell_other',
    ];

    private const array PUBLICATIONS = [
        2026 => ['edition' => 'fsa-2026-2027-pell-2026-11-30', 'reviewed_on' => '2026-11-30',
            'references' => [
                'https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7',
                'https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol3',
            ]],
        2027 => ['edition' => 'fsa-2027-2028-pell-evidence-2026-12-02', 'reviewed_on' => '2026-12-02',
            'references' => [
                'https://fsapartners.ed.gov/sites/default/files/2026-06/' .
                    '2728StudentAidIndexSAIandPellGrantEligibilityGuide.pdf',
                'https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2027-2028/' .
                    'application-and-verification-guide/ch3-student-aid-index-sai-and-pell-grant-eligibility',
                'https://www.ecfr.gov/current/title-34/part-690',
                'https://www.ecfr.gov/current/title-34/section-668.32',
                'https://www.govinfo.gov/content/pkg/FR-2026-05-19/html/2026-10013.htm',
            ]],
    ];

    public static function years(): array
    {
        return array_reverse(array_keys(self::PUBLICATIONS));
    }

    public static function catalog(int $year): array
    {
        $publication = self::PUBLICATIONS[$year]
        ?? throw new \InvalidArgumentException(trans('No reviewed Pell rules exist for this award year.'));
        return [
            'year' => $year,
            'edition' => $publication['edition'],
            'reviewed_on' => $publication['reviewed_on'],
            'requirements' => [
                'pell_program' => $year === 2027
                    ? trans('Pell program, prior credentials and any approved teacher or workforce pathway')
                    : trans('Pell program, prior credentials and any permitted pathway'),
                'pell_isir' => trans('Pell ISIR indicators, SAI limit and any permitted special rule'),
                'pell_enrollment' => trans('Pell coursework, enrollment and payment-period qualification'),
                'pell_costs' => trans('Pell cost basis and non-federal grant or scholarship restriction'),
                'pell_lifetime' => trans('Current COD lifetime eligibility used'),
                'pell_coordination' => trans('Prior-school, concurrent, annual and year-round Pell coordination'),
                'pell_other' => trans('Remaining Pell requirements, deadlines and special circumstances'),
            ],
            'references' => $publication['references'],
        ];
    }

    public static function percentage(string $value): int
    {
        if (preg_match('/^(0|[1-9][0-9]{0,3})(?:\.([0-9]{1,3}))?$/D', $value, $parts) !== 1) {
            throw new \InvalidArgumentException(trans('Enter lifetime use as a percentage with up to three decimals.'));
        }
        return (int) $parts[1] * 1000 + (int) str_pad($parts[2] ?? '', 3, '0');
    }

    public static function blockers(array $review): array
    {
        $blocked = [];
        foreach ($review['findings'] as $code => $finding) {
            if (!in_array($finding['status'], ['satisfied', 'documented_exception'], true)) {
                $blocked[] = $code;
            }
        }
        if ($review['leu_milli'] === null || $review['leu_milli'] >= 600000) {
            $blocked[] = 'pell_lifetime';
        }
        return array_values(array_unique($blocked));
    }

    public static function validate(#[\SensitiveParameter] array $review, #[\SensitiveParameter] array $general): void
    {
        LedgerSchema::keys($review, ['rules', 'findings', 'leu_milli', 'outcome', 'qualified',
            ...(array_key_exists('cost_review', $review) ? ['cost_review'] : []),
            ...(array_key_exists('scheduled_review', $review) ? ['scheduled_review'] : []),
            ...(array_key_exists('term_review', $review) ? ['term_review'] : []),
            ...(array_key_exists('payment_review', $review) ? ['payment_review'] : []),
            ...(array_key_exists('payment_reconciliation', $review) ? ['payment_reconciliation'] : []),
            ...(array_key_exists('institutional_correction', $review) ? ['institutional_correction'] : []),
            ...(array_key_exists('recalculation', $review) ? ['recalculation'] : [])]);
        if (($review['institutional_correction'] ?? null) !== null) {
            PellInstitutionalCorrection::validate($review['institutional_correction'], $general);
        }
        if (($review['payment_reconciliation'] ?? null) !== null) {
            PellPaymentReconciliation::validate($review['payment_reconciliation'], $general);
        }
        if (($review['recalculation'] ?? null) !== null) {
            PellRecalculation::validate($review['recalculation'], $general);
        }
        if (($review['cost_review'] ?? null) !== null) {
            PellCosts::validate($review['cost_review'], $general);
        }
        if (($review['scheduled_review'] ?? null) !== null) {
            PellScheduledAward::validate($review['scheduled_review'], $general);
        }
        if (($review['term_review'] ?? null) !== null) {
            PellTermAward::validate($review['term_review'], $general);
        }
        if (($review['payment_review'] ?? null) !== null) {
            PellPaymentLimits::validate($review['payment_review'], $general);
        }
        $rules = $review['rules'];
        LedgerSchema::keys($rules, ['year', 'edition', 'reviewed_on', 'requirements', 'references']);
        LedgerSchema::keys($rules['requirements'], self::CHECKS);
        EligibilityRules::date($rules['reviewed_on']);
        SapRules::text($rules['edition'], 100);
        foreach ($rules['requirements'] as $label) {
            SapRules::text($label, 200);
        }
        if (
            $rules['year'] !== $general['year'] || $rules['reviewed_on'] > $general['reviewed_on'] ||
            $review['qualified'] !== true || !in_array($review['outcome'], ['clear', 'follow_up'], true) ||
            !is_array($rules['references']) || !array_is_list($rules['references']) ||
            count($rules['references']) < 1 || count($rules['references']) > 5
        ) {
            throw new \InvalidArgumentException();
        }
        foreach ($rules['references'] as $reference) {
            SapRules::text($reference, 300);
        }
        EligibilityRules::findings($review['findings'], $general['reviewed_on'], self::CHECKS);
        $leu = $review['leu_milli'];
        $finding = $review['findings']['pell_lifetime']['status'];
        if (
            ($leu !== null && (!is_int($leu) || $leu < 0 || $leu > 9999999)) ||
            ($finding === 'unknown' ? $leu !== null : $leu === null) ||
            $finding === 'documented_exception' ||
            ($finding === 'satisfied' && $leu >= 600000) ||
            ($finding === 'not_satisfied' && $leu < 600000)
        ) {
            throw new \InvalidArgumentException(trans('The lifetime finding must match the actual COD percentage.'));
        }
        if (
            !$general['voided'] && $review['outcome'] === 'clear' &&
            ($general['outcome'] !== 'clear' || EligibilityRules::blockers($general) !== [] ||
                self::blockers($review) !== [])
        ) {
            throw new \InvalidArgumentException(trans(
                'Resolve general and Pell findings before clearing the Pell review.'
            ));
        }
    }
}
