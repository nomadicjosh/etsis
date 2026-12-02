<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Finance\StudentAccount;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** Amounts come from the protected account, never browser classifications or a projected balance. */
final class PellCashSources
{
    public static function input(
        #[\SensitiveParameter] StudentAccount $account,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] array $period,
        string $today,
    ): array {
        LedgerSchema::keys($input, ['credits', 'charges', 'cash_payments', 'lots', 'reference', 'qualifications']);
        $choices = [];
        foreach (['credits', 'charges', 'cash_payments'] as $group) {
            if (!is_array($input[$group]) || !array_is_list($input[$group]) || count($input[$group]) > 1000) {
                throw new InvalidArgumentException();
            }
            $choices[$group] = [];
            foreach ($input[$group] as $row) {
                LedgerSchema::keys($row, $group === 'charges' ? ['id', 'allowable_minor'] : ['id', 'title_iv']);
                new EntityId($row['id']);
                if (isset($choices[$group][$row['id']])) {
                    throw new InvalidArgumentException();
                }
                $choices[$group][$row['id']] = $row;
            }
        }
        $result = ['currency' => $account->balance()->currency, 'period_id' => $account->termId()->value,
            'first_day' => $period['source']['starts_on'], 'reviewed_on' => $today,
            'reference' => $input['reference'], 'lots' => $input['lots'],
            'credits' => [], 'charges' => [], 'cash_payments' => []];
        foreach ($account->entries() as $entry) {
            if (
                $entry['reversed'] || isset($entry['corrected_by_operation_id']) ||
                $entry['type'] === 'charge_credit' ||
                isset($entry['pell_cash_restoration_id']) || isset($entry['pell_cash_check_void_id']) ||
                isset($entry['pell_program_return_id'])
            ) {
                continue;
            }
            $group = match ($entry['type']) {
                'charge' => 'charges', 'payment' => 'credits', 'refund' => 'cash_payments',
                default => throw new InvalidArgumentException(),
            };
            $id = $entry['operation_id'];
            $choice = $choices[$group][$id] ?? throw new InvalidArgumentException(
                trans('Classify every actual current account source before reviewing Pell cash.')
            );
            unset($choices[$group][$id]);
            if ($group === 'charges') {
                $result[$group][] = $choice + ['minor' => $entry['minor'],
                    'credited_minor' => $entry['credited_minor'] ?? 0];
            } else {
                if (
                    $group === 'cash_payments' && isset($entry['pell_cash_payment_id']) && $choice['title_iv'] !== true
                ) {
                    throw new InvalidArgumentException(trans('Retain the actual known Title IV recipient payment.'));
                }
                if (
                    $group === 'credits' && (
                    (isset($entry['pell_award_id']) && $choice['title_iv'] !== true) ||
                    ((isset($entry['aid_package_id']) || isset($entry['payment_origin'])) &&
                        $choice['title_iv'] !== false)
                    )
                ) {
                    throw new InvalidArgumentException(trans(
                        'Retain the actual known Pell or non-Title-IV receipt classification.'
                    ));
                }
                $result[$group][] = $choice + ['minor' => $entry['minor'],
                    $group === 'credits' ? 'reversed_minor' : 'returned_minor' =>
                        $group === 'credits' ? ($entry['pell_returned_minor'] ?? 0) : ($entry['returned_minor'] ?? 0)];
            }
        }
        foreach ($choices as $rows) {
            if ($rows !== []) {
                throw new InvalidArgumentException(trans(
                    'Cash choices must match actual current account sources exactly.'
                ));
            }
        }
        LedgerSchema::keys($input['qualifications'], [
            'inventory_qualified', 'classification_qualified', 'allowability_qualified', 'cash_qualified',
            'original_creation_qualified', 'ordinary_deadline_qualified',
        ]);
        return $result + $input['qualifications'];
    }

    /** Reusing a known remaining lot cannot move its original deadline to a newer disbursement. */
    public static function retainLots(
        #[\SensitiveParameter] array $previous,
        #[\SensitiveParameter] array $current,
    ): void {
        $old = array_column($previous['lots'], null, 'id');
        $new = array_column($current['lots'], null, 'id');
        $retained = \Brick\Math\BigInteger::zero();
        foreach ($old as $id => $lot) {
            if (isset($new[$id])) {
                if (
                    $lot['created_on'] !== $new[$id]['created_on'] ||
                    $new[$id]['outstanding_minor'] > $lot['outstanding_minor']
                ) {
                    throw new InvalidArgumentException(trans(
                        'Preserve original credit-balance lots and their remaining amounts.'
                    ));
                }
                $retained = $retained->plus($new[$id]['outstanding_minor']);
            }
        }
        $minimum = \Brick\Math\BigInteger::min(
            \Brick\Math\BigInteger::of($previous['outstanding_minor']),
            \Brick\Math\BigInteger::of($current['outstanding_minor'])
        );
        if (!$retained->isEqualTo($minimum)) {
            throw new InvalidArgumentException(trans(
                'A later review cannot replace or postpone an existing cash obligation.'
            ));
        }
    }
}
