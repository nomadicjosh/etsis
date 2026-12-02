<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\ValueObject\PellWebReconciliationRules;
use Domain\Finance\ValueObject\LedgerSchema;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** Qualified mapping of an actual incoming checkpoint; callers authorize and verify the paired money inventory. */
final class PellWebReconciliationSources
{
    public static function capture(
        #[\SensitiveParameter] array $root,
        #[\SensitiveParameter] array $parent,
        #[\SensitiveParameter] array $peers,
        #[\SensitiveParameter] array $inventory,
        #[\SensitiveParameter] array $input
    ): array {
        PellWebReconciliationRules::input($input);
        $observation = array_find($root['state']['web_responses'], static fn(array $o): bool =>
            $o['file']['id'] === $input['web_id']) ?? throw new InvalidArgumentException();
        if (
            $root['state']['request']['facts']['purpose'] !== 'origination' ||
            PellFederalReportChain::outcome($root) !== 'A'
        ) {
            throw new InvalidArgumentException(trans('Select the genuinely accepted original Pell identity.'));
        }
        $credits = array_column($inventory['items'], null, 'credit_id');
        $selected = array_map(static fn(string $id): array =>
            $credits[$id] ?? throw new InvalidArgumentException(), $input['credit_ids']);
        usort($selected, static fn(array $a, array $b): int => $a['credit_id'] <=> $b['credit_id']);
        $first = $selected[0];
        $reductions = [];
        foreach ($selected as $credit) {
            foreach (['source_id', 'disbursed_on', 'period_starts_on', 'period_ends_on', 'timezone'] as $key) {
                if ($credit[$key] !== $first[$key]) {
                    throw new InvalidArgumentException(trans('Preserve the genuine original credit group and dates.'));
                }
            }
            foreach ($credit['reductions'] as $reduction) {
                $reductions[] = ['credit_id' => $credit['credit_id'], 'event_id' => $reduction['event_id'],
                    'amount_minor' => $reduction['amount_minor']];
            }
        }
        $checkpoint = $observation['result']['checkpoint'];
        $preview = ['number' => $checkpoint['number'], 'sequence' => $checkpoint['sequence'],
            'previous_sequence' => $checkpoint['previous_sequence'], 'disbursed_on' => $first['disbursed_on'],
            'period_starts_on' => $first['period_starts_on'], 'period_ends_on' => $first['period_ends_on'],
            'timezone' => $first['timezone'], 'gross_minor' => array_sum(array_column($selected, 'gross_minor')),
            'reduced_minor' => array_sum(array_column($selected, 'reduced_minor')),
            'amount_minor' => array_sum(array_column($selected, 'net_minor')), 'reduction_events' => $reductions];
        $last = $parent['history'][count($parent['history']) - 1];
        $basis = ['parent' => ['id' => $parent['id'], 'version' => $parent['version'],
            'event_id' => $last['event_id'], 'source_hash' => LedgerSchema::hash($parent['definition'])],
            'root' => PellFederalReportChain::position($root),
            'observation' => \Domain\Aid\ValueObject\FederalExchangeRules::sourcePosition($root['id'], $observation),
            'peers' => array_map(PellFederalReportChain::position(...), array_values(array_filter(
                $peers,
                static fn(array $r): bool => $r['id'] !== $root['id']
            ))), 'financial_hash' => $inventory['basis_hash'],
            'observations' => PellWebReconciliationRules::observations($root['state'], $checkpoint['number'])];
        $action = $input + ['basis' => $basis, 'preview' => $preview];
        PellWebReconciliationRules::action($action);
        PellFederalReportChain::proposedWeb($peers, $root, $action);
        return ['basis' => $basis, 'preview' => $preview];
    }
}
