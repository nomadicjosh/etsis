<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Brick\Math\BigInteger;
use Domain\Aid\Service\PellPaidRevisionSources;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** Actual held-funds planning; this calculation creates neither student debt nor a bank instruction. */
final class PellHeldReturnRules
{
    public static function catalog(int $year): array
    {
        PellCashRules::catalog($year);
        return ['year' => $year, 'edition' => 'fsa-2026-2027-pell-held-return-2026-12-02',
            'method' => 'recorded_revised_allocation_excess', 'cod_required' => true,
            'references' => [
                'https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol4/' .
                    'ch3-overawards-and-overpayments',
                'https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol4/' .
                    'ch4-returning-title-iv-funds',
            ]];
    }

    private static function selections(#[\SensitiveParameter] array $rows, bool $required): array
    {
        if (!array_is_list($rows) || count($rows) > ($required ? 63 : 1000) || $required && $rows === []) {
            throw new InvalidArgumentException();
        }
        $result = [];
        foreach ($rows as $row) {
            LedgerSchema::keys($row, ['id', 'amount_minor']);
            new EntityId($row['id']);
            if (
                isset($result[$row['id']]) || !is_int($row['amount_minor']) ||
                $row['amount_minor'] < 1 || $row['amount_minor'] > 99999999
            ) {
                throw new InvalidArgumentException();
            }
            $result[$row['id']] = $row['amount_minor'];
        }
        return $result;
    }

    /**
     * The caller captures complete genuine paired account/GL reductions and current cash classifications.
     * Original approvals remain immutable; remaining availability always comes from current net credits.
     */
    public static function calculate(
        #[\SensitiveParameter] array $definition,
        #[\SensitiveParameter] array $financial,
        #[\SensitiveParameter] array $cash,
        string $sourceId,
        #[\SensitiveParameter] array $credits,
        #[\SensitiveParameter] array $lots,
        array $rules
    ): array {
        new EntityId($sourceId);
        if (LedgerSchema::hash($rules) !== LedgerSchema::hash(self::catalog($definition['year']))) {
            throw new InvalidArgumentException();
        }
        $allocation = $definition['paid_allocation'] ?? throw new InvalidArgumentException(
            trans('Record the actual revised Pell allocation before returning its held excess.')
        );
        PellPaidAllocationRules::allocation($allocation);
        if (
            $definition['paid_revision'] === null ||
            $allocation['choice']['revision_id'] !== $definition['paid_revision']['id']
        ) {
            throw new InvalidArgumentException(trans('Use the current recorded paid revision and allocation.'));
        }
        $position = PellPaidRevisionSources::preview(
            $definition,
            $allocation['basis']['calculations'],
            $financial
        );
        $period = array_find($position['periods'], static fn(array $r): bool => $r['case_id'] === $sourceId)
        ?? throw new InvalidArgumentException();
        $approved = array_find($allocation['choice']['periods'], static fn(array $r): bool =>
            $r['case_id'] === $sourceId) ?? throw new InvalidArgumentException();
        $original = array_find($definition['periods'], static fn(array $r): bool =>
            $r['source']['id'] === $sourceId) ?? throw new InvalidArgumentException();
        if (
            $cash['period_id'] !== $original['source']['period_id'] ||
            $cash['first_day'] !== $original['source']['starts_on'] ||
            $cash['reviewed_on'] < $allocation['on'] ||
            $cash['reviewed_on'] < $allocation['choice']['effective_on']
        ) {
            throw new InvalidArgumentException(trans('Retain the original paid period and actual current cash date.'));
        }
        $cashRules = PellCashRules::catalog($definition['year']);
        $before = PellCashRules::position($cash, $cashRules);
        $selected = self::selections($credits, true);
        $lotChoices = self::selections($lots, false);
        $amount = array_sum($selected);
        $excess = max(0, $period['net_minor'] - $approved['amount_minor']);
        if ($amount > 99999999 || $amount > $excess) {
            throw new InvalidArgumentException(trans('Return only the actual remaining excess above this allocation.'));
        }
        $items = array_column($financial, null, 'credit_id');
        $actions = array_column($definition['financial_actions'], null, 'id');
        $cashCredits = array_column($cash['credits'], null, 'id');
        $allocations = [];
        $account = null;
        foreach ($selected as $id => $minor) {
            $a = $actions[$id] ?? throw new InvalidArgumentException();
            $item = $items[$id] ?? throw new InvalidArgumentException();
            $operation = PellReceipt::forAction(new EntityId($id))->value;
            $actual = $cashCredits[$operation] ?? throw new InvalidArgumentException();
            $account ??= $a['account_id'];
            if (
                $a['source_id'] !== $sourceId || $a['account_id'] !== $account || $minor > $item['net_minor'] ||
                $actual['title_iv'] !== true || $actual['minor'] !== $a['amount_minor'] ||
                $actual['reversed_minor'] !== $item['reduced_minor']
            ) {
                throw new InvalidArgumentException(
                    trans('Allocate only genuine current remaining original Pell credits.')
                );
            }
            $allocations[] = ['id' => $id, 'amount_minor' => $minor, 'original_minor' => $a['amount_minor'],
                'counterpart' => $a['counterpart']];
            $cashCredits[$operation]['reversed_minor'] += $minor;
        }
        $cash['credits'] = array_values($cashCredits);
        $remaining = array_column($cash['lots'], null, 'id');
        foreach ($lotChoices as $id => $minor) {
            if (!isset($remaining[$id]) || $minor > $remaining[$id]['outstanding_minor']) {
                throw new InvalidArgumentException(trans('Use only the genuine remaining original cash lots.'));
            }
            $remaining[$id]['outstanding_minor'] -= $minor;
        }
        $cash['lots'] = array_values(array_filter($remaining, static fn(array $r): bool =>
            $r['outstanding_minor'] > 0));
        $after = PellCashRules::position($cash, $cashRules);
        $lotReduction = BigInteger::of($before['outstanding_minor'])->minus($after['outstanding_minor']);
        if (
            !$lotReduction->isEqualTo(array_sum($lotChoices)) || $lotReduction->isNegative() ||
            $lotReduction->isGreaterThan($amount)
        ) {
            throw new InvalidArgumentException(
                trans('Reduce exactly the affected cash lots without renewing a deadline.')
            );
        }
        $fundingRequired = BigInteger::max(
            BigInteger::zero(),
            BigInteger::of($after['account_balance_minor'])->minus(
                BigInteger::max(BigInteger::zero(), BigInteger::of($before['account_balance_minor']))
            )
        );
        $recipientRequired = BigInteger::of($after['cash_exceeds_current_credit_minor']);
        return ['source_kind' => 'institution_held', 'payment_id' => null, 'account_id' => $account,
            'source_id' => $sourceId, 'revision_id' => $definition['paid_revision']['id'],
            'allocation_id' => $allocation['id'], 'approved_minor' => $approved['amount_minor'],
            'net_before_minor' => $period['net_minor'], 'amount_minor' => $amount,
            'net_after_minor' => $period['net_minor'] - $amount,
            'remaining_excess_minor' => $excess - $amount,
            'credit_allocations' => $allocations, 'lot_reduction_minor' => $lotReduction->toInt(),
            'cash_before' => $before, 'cash_after' => $after,
            'independent_funding_required_minor' => (string) $fundingRequired,
            'recipient_resolution_required_minor' => (string) $recipientRequired,
            'postable' => $fundingRequired->isZero() && $recipientRequired->isZero() &&
                $before['status'] !== 'reconciliation_required'];
    }
}
