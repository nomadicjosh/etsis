<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\ValueObject\FederalExchangeRules;
use Domain\Aid\ValueObject\PellCorrectionReconciliationRules;
use Domain\Finance\ValueObject\LedgerSchema;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** A correction qualifies existing facts; it never creates or alters a financial movement. */
final class PellCorrectionReconciliationSources
{
    public static function capture(
        #[\SensitiveParameter] array $root,
        #[\SensitiveParameter] array $parent,
        #[\SensitiveParameter] array $peers,
        #[\SensitiveParameter] array $inventory,
        #[\SensitiveParameter] array $input
    ): array {
        PellCorrectionReconciliationRules::input($input);
        $o = PellCorrectionReconciliationRules::observation(
            $root['state'],
            $input['response_id'],
            $input['source_kind']
        );
        $d = PellCorrectionReconciliationRules::corrected($o);
        $credits = array_column($inventory['items'], null, 'credit_id');
        $selected = array_map(static fn(string $id): array =>
            $credits[$id] ?? throw new InvalidArgumentException(), $input['credit_ids']);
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
        $v = $d['values'];
        $preview = ['number' => $v['number'], 'sequence' => $v['sequence'],
            'previous_sequence' => $v['previous_sequence'], 'disbursed_on' => $first['disbursed_on'],
            'period_starts_on' => $first['period_starts_on'], 'period_ends_on' => $first['period_ends_on'],
            'timezone' => $first['timezone'], 'gross_minor' => array_sum(array_column($selected, 'gross_minor')),
            'reduced_minor' => array_sum(array_column($selected, 'reduced_minor')),
            'amount_minor' => array_sum(array_column($selected, 'net_minor')), 'reduction_events' => $reductions,
            'reporting' => $v['reporting']];
        foreach (['disbursed_on', 'period_starts_on', 'period_ends_on', 'amount_minor'] as $key) {
            if ($preview[$key] !== $v[$key]) {
                throw new InvalidArgumentException(trans('Resolve the corrected federal values against genuine local ' .
                    'financial facts before qualification.'));
            }
        }
        $last = $parent['history'][count($parent['history']) - 1];
        $basis = ['parent' => ['id' => $parent['id'], 'version' => $parent['version'],
            'event_id' => $last['event_id'], 'source_hash' => LedgerSchema::hash($parent['definition'])],
            'root' => PellFederalReportChain::position($root),
            'observation' => FederalExchangeRules::sourcePosition($root['id'], $o),
            'peers' => array_map(PellFederalReportChain::position(...), array_values(array_filter(
                $peers,
                static fn(array $r): bool => $r['id'] !== $root['id']
            ))), 'financial_hash' => $inventory['basis_hash'],
            'observations' => PellCorrectionReconciliationRules::observations(
                $root['state'],
                $input['source_kind'],
                $v['number']
            )];
        $action = $input + ['basis' => $basis, 'preview' => $preview];
        PellCorrectionReconciliationRules::action($action);
        PellFederalReportChain::proposedCorrection($peers, $root, $action);
        return ['basis' => $basis, 'preview' => $preview];
    }
}
