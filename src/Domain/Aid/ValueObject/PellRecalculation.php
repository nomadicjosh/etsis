<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** A later annual-input calculation over a genuine retained term, without a new eligibility decision. */
final class PellRecalculation
{
    public static function apply(array $before, array $fact, array $scheduledRules, array $termRules): array
    {
        $pell = $before['pell_review'] ?? null;
        if (
            $before['voided'] || $before['outcome'] !== 'clear' || ($pell['outcome'] ?? null) !== 'clear' ||
            ($pell['cost_review'] ?? null) === null || ($pell['scheduled_review'] ?? null) === null ||
            ($pell['term_review'] ?? null) === null
        ) {
            throw new \InvalidArgumentException(trans('Choose a clear recorded Pell term calculation to recalculate.'));
        }
        $after = $before;
        $after['action_on'] = $fact['reviewed_on'];
        $annual = $fact['annual_outcome'] ?? null;
        $result = $annual === null
        ? PellScheduledAward::calculate($scheduledRules, $fact['calculation_source'], $pell['cost_review'])
        : PellAnnualOutcome::scheduled($annual, $scheduledRules, $fact['calculation_source'], $pell['cost_review']);
        $scheduled = ['rules' => $scheduledRules, 'source' => $fact['calculation_source'],
            'qualified' => true, 'result' => $result];
        $term = array_intersect_key($pell['term_review'], array_flip(PellTermAward::INPUTS));
        $after['pell_review'] = array_replace($pell, [
            'scheduled_review' => $scheduled,
            'term_review' => $term + ['rules' => $termRules,
                'result' => PellTermAward::calculate($term, $scheduled, $pell['cost_review'])],
            'payment_review' => null, 'recalculation' => $fact,
            ...(array_key_exists('payment_reconciliation', $pell) ? ['payment_reconciliation' => null] : []),
            ...(array_key_exists('institutional_correction', $pell) ? ['institutional_correction' => null] : []),
        ]);
        return $after;
    }

    public static function validate(array $fact, array $general): void
    {
        LedgerSchema::keys($fact, ['reviewed_on', 'basis', 'isir', 'calculation_source', 'qualified',
            ...(array_key_exists('year_review', $fact) ? ['year_review'] : []),
            ...(array_key_exists('annual_outcome', $fact) ? ['annual_outcome'] : [])]);
        if (($fact['annual_outcome'] ?? null) !== null) {
            if ($fact['annual_outcome']['rules']['reviewed_on'] > $fact['reviewed_on']) {
                throw new \InvalidArgumentException();
            }
            PellAnnualOutcome::scheduled(
                $fact['annual_outcome'],
                $general['pell_review']['scheduled_review']['rules'],
                $fact['calculation_source'],
                $general['pell_review']['cost_review']
            );
        }
        if (($fact['year_review'] ?? null) !== null) {
            PellYearReview::validate($fact['year_review'], $fact['basis'], $general);
        }
        EligibilityRules::date($fact['reviewed_on']);
        EligibilityRules::isirSource($fact['isir'], $general);
        LedgerSchema::keys($fact['basis'], ['version', 'event_id', 'source_hash']);
        new EntityId($fact['basis']['event_id']);
        if (
            $fact['qualified'] !== true || $fact['reviewed_on'] < $general['reviewed_on'] ||
            $fact['reviewed_on'] > $general['action_on'] ||
            !is_int($fact['basis']['version']) || $fact['basis']['version'] < 1 || $fact['basis']['version'] > 63 ||
            !is_string($fact['basis']['source_hash']) ||
            preg_match('/^[a-f0-9]{64}$/D', $fact['basis']['source_hash']) !== 1 ||
            !$fact['isir']['intake_ready'] || $fact['isir']['disposition'] !== 'reviewed' ||
            ($general['pell_review']['payment_review'] ?? null) !== null ||
            LedgerSchema::hash($fact['calculation_source']) !==
                LedgerSchema::hash($general['pell_review']['scheduled_review']['source'])
        ) {
            throw new \InvalidArgumentException(trans('Retain a qualified source-bound Pell recalculation.'));
        }
    }

    public static function transition(?array $before, array $after, ?array $previous): void
    {
        $fact = $after['pell_review']['recalculation'] ?? null;
        if ($fact === null || $after['voided']) {
            return;
        }
        if (
            $before !== null && ($after['pell_review']['payment_reconciliation'] ?? null) !== null &&
            PellPaymentReconciliation::sameCalculation($before, $after)
        ) {
            return;
        }
        if (
            $before === null || $previous === null || $fact['reviewed_on'] < $before['action_on'] ||
            LedgerSchema::hash($fact['basis']) !== LedgerSchema::hash([
                'version' => $previous['version'], 'event_id' => $previous['event_id'],
                'source_hash' => LedgerSchema::hash($before),
            ]) ||
            LedgerSchema::hash($after) !== LedgerSchema::hash(self::apply(
                $before,
                $fact,
                $after['pell_review']['scheduled_review']['rules'],
                $after['pell_review']['term_review']['rules']
            ))
        ) {
            throw new \InvalidArgumentException(trans('Preserve the actual preceding eligibility and term facts.'));
        }
    }
}
