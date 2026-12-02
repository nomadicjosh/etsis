<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\ValueObject\PellPaidRevisionRules;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** Actual recalculated targets and verified local money are separate from a future payment clearance. */
final class PellPaidRevisionSources
{
    /** Later genuine reductions do not invalidate the retained original decision or receipt. */
    public static function verifyRetainedFinancial(
        #[\SensitiveParameter] array $original,
        #[\SensitiveParameter] array $current
    ): void {
        PellPaidRevisionRules::financialItems($original);
        PellPaidRevisionRules::financialItems($current);
        $now = array_column($current, null, 'credit_id');
        $mutable = array_flip(['reductions', 'reduced_minor', 'net_minor']);
        foreach ($original as $item) {
            $actual = $now[$item['credit_id']] ?? throw new CorruptHistoryException();
            if (
                LedgerSchema::hash(array_diff_key($item, $mutable)) !==
                LedgerSchema::hash(array_diff_key($actual, $mutable))
            ) {
                throw new CorruptHistoryException();
            }
            $reductions = array_column($actual['reductions'], null, 'event_id');
            foreach ($item['reductions'] as $reduction) {
                if (
                    LedgerSchema::hash($reduction) !==
                    LedgerSchema::hash($reductions[$reduction['event_id']] ?? null)
                ) {
                    throw new CorruptHistoryException();
                }
            }
        }
    }

    public static function preview(
        #[\SensitiveParameter] array $definition,
        #[\SensitiveParameter] array $calculations,
        #[\SensitiveParameter] array $items
    ): array {
        PellPaidRevisionRules::sources($calculations);
        PellPaidRevisionRules::financialItems($items);
        if (
            $definition['year'] !== $calculations['year'] || $definition['financial_actions'] === [] ||
            $definition['cancelled'] || !array_is_list($items) || count($items) > 63
        ) {
            throw new InvalidArgumentException();
        }
        $cases = array_column($calculations['cases'], null, 'id');
        foreach ($definition['periods'] as $period) {
            $c = $cases[$period['source']['id']] ?? throw new InvalidArgumentException(
                trans('Retain every originally authorized period in the complete revised calculation.')
            );
            foreach (['pursuit_id', 'period_id', 'starts_on', 'ends_on'] as $key) {
                $actual = $key === 'pursuit_id' ? $c[$key] : $c['period'][$key === 'period_id' ? 'id' : $key];
                if ($period['source'][$key] !== $actual) {
                    throw new InvalidArgumentException(trans('Qualify changes to original paid-period identity ' .
                        'and dates through their separate correction workflow.'));
                }
            }
        }
        $actions = array_column($definition['financial_actions'], null, 'id');
        $seen = [];
        $totals = [];
        foreach ($items as $item) {
            $a = $actions[$item['credit_id']] ?? throw new InvalidArgumentException();
            $c = $cases[$a['source_id']] ?? throw new InvalidArgumentException();
            $original = $a['authorization']['period']['source'];
            if (
                isset($seen[$a['id']]) || $item['source_id'] !== $a['source_id'] ||
                $item['disbursed_on'] !== $a['posted_on'] || $item['timezone'] !== $a['accounting']['timezone'] ||
                $item['period_starts_on'] !== $original['starts_on'] ||
                $item['period_ends_on'] !== $original['ends_on'] ||
                $c['period']['id'] !== $original['period_id'] || $c['pursuit_id'] !== $original['pursuit_id'] ||
                $item['gross_minor'] !== $a['amount_minor'] || !is_int($item['reduced_minor']) ||
                $item['reduced_minor'] < 0 || $item['reduced_minor'] > $item['gross_minor'] ||
                $item['net_minor'] !== $item['gross_minor'] - $item['reduced_minor'] ||
                array_sum(array_column($item['reductions'], 'amount_minor')) !== $item['reduced_minor']
            ) {
                throw new InvalidArgumentException();
            }
            $seen[$a['id']] = true;
            $totals[$a['source_id']] ??= ['gross_minor' => 0, 'reduced_minor' => 0, 'net_minor' => 0];
            foreach (['gross_minor', 'reduced_minor', 'net_minor'] as $key) {
                $totals[$a['source_id']][$key] += $item[$key];
            }
        }
        if (count($seen) !== count($actions)) {
            throw new InvalidArgumentException(trans('Reconcile every genuine original credit and reduction.'));
        }
        $periods = [];
        foreach ($calculations['cases'] as $c) {
            $target = $c['term']['term_display_minor'];
            $money = $totals[$c['id']] ?? ['gross_minor' => 0, 'reduced_minor' => 0, 'net_minor' => 0];
            $periods[] = ['case_id' => $c['id'], 'program' => $c['program'], 'period' => $c['period'],
                'target_minor' => $target, ...$money,
                'excess_local_net_minor' => max(0, $money['net_minor'] - $target),
                'target_above_local_net_minor' => max(0, $target - $money['net_minor'])];
        }
        usort($periods, static fn(array $a, array $b): int =>
            [$a['period']['starts_on'], $a['case_id']] <=> [$b['period']['starts_on'], $b['case_id']]);
        return ['previous_approved_minor' => $definition['total_minor'],
            'target_minor' => array_sum(array_column($periods, 'target_minor')),
            'gross_minor' => array_sum(array_column($periods, 'gross_minor')),
            'reduced_minor' => array_sum(array_column($periods, 'reduced_minor')),
            'net_minor' => array_sum(array_column($periods, 'net_minor')),
            'excess_local_net_minor' => array_sum(array_column($periods, 'excess_local_net_minor')),
            'target_above_local_net_minor' => array_sum(array_column($periods, 'target_above_local_net_minor')),
            'cash_followup_required' => true, 'federal_followup_required' => true, 'periods' => $periods];
    }
}
