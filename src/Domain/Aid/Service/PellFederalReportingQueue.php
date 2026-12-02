<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\ValueObject\FederalExchangeQueue;
use Domain\Aid\ValueObject\PellDisbursementReportRules;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\ConcurrentModificationException;

/** Local reporting follow-up only. No inference of complete agency inventory or permission to prepare. */
final class PellFederalReportingQueue
{
    public const array COUNTS = ['unreported', 'adjustment', 'file_followup', 'review', 'current'];
    public const array FILTERS = ['pending', ...self::COUNTS, 'all'];

    public static function summarize(
        #[\SensitiveParameter] array $peers,
        #[\SensitiveParameter] array $inventory,
        #[\SensitiveParameter] array $summaries
    ): array {
        $credits = array_column($inventory, null, 'credit_id');
        $states = [];
        foreach ($credits as $id => $credit) {
            // An unassigned zero requires actual external-history qualification, never an invented positive report.
            $states[$id] = $credit['net_minor'] > 0 ? 'unreported' : 'review';
        }
        try {
            $nodes = PellFederalReportChain::nodes($peers);
            $groups = [];
            foreach ($nodes as $node) {
                $groups[$node['number']][] = $node;
            }
            $assigned = [];
            foreach ($groups as $number => $group) {
                $ids = [];
                foreach ($group as $node) {
                    foreach ($node['credit_ids'] as $id) {
                        if (!isset($credits[$id])) {
                            throw new CorruptHistoryException();
                        }
                        if (isset($assigned[$id]) && $assigned[$id] !== $number) {
                            throw new \InvalidArgumentException();
                        }
                        $assigned[$id] = $number;
                        $ids[$id] = true;
                    }
                }
                $state = 'file_followup';
                if (!array_any($group, static fn(#[\SensitiveParameter] array $node): bool => $node['code'] === '?')) {
                    $first = $group[0];
                    $chain = PellFederalReportChain::group($peers, $first, $first['disbursed_on']);
                    $last = $chain['previous'];
                    if ($last['accepted']) {
                        try {
                            PellFederalReportChain::net($last, $inventory);
                            $recorded = PellDisbursementReportRules::reductionEvents(
                                $last['reduction_events'],
                                $last['credit_ids']
                            );
                            $actual = [];
                            foreach ($last['credit_ids'] as $id) {
                                foreach ($credits[$id]['reductions'] as $reduction) {
                                    $actual[$id][$reduction['event_id']] = $reduction['amount_minor'];
                                }
                            }
                            $state = $recorded == $actual ? 'current' : 'adjustment';
                        } catch (ConcurrentModificationException) {
                            $state = 'adjustment';
                        }
                    }
                }
                foreach (array_keys($ids) as $id) {
                    $states[$id] = $state;
                }
            }
            foreach ($summaries as $summary) {
                if (FederalExchangeQueue::kind($summary) === 'review') {
                    // A known unresolved processing/source exception must not disappear behind a current amount.
                    $states = array_fill_keys(array_keys($credits), 'review');
                    break;
                }
            }
        } catch (\InvalidArgumentException | ConcurrentModificationException) {
            $states = array_fill_keys(array_keys($credits), 'review');
        }
        $counts = array_fill_keys(self::COUNTS, 0);
        $due = null;
        foreach ($states as $id => $state) {
            $counts[$state]++;
            if ($state === 'unreported') {
                $date = $credits[$id]['reporting_due_on'];
                $due = $due === null || $date < $due ? $date : $due;
            }
        }
        return ['counts' => $counts, 'initial_reporting_due_on' => $due];
    }

    public static function matches(#[\SensitiveParameter] array $item, string $filter): bool
    {
        return $filter === 'all' || ($filter === 'pending'
            ? array_sum($item['counts']) > $item['counts']['current']
            : $item['counts'][$filter] > 0);
    }
}
