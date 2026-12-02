<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** Bank returns and actual check cancellations retain distinct facts while restoring available funds. */
final class PellCashRestorationRules
{
    public const array QUALIFICATIONS = ['scope_qualified', 'bank_settled_qualified', 'ownership_qualified',
        'allocation_qualified', 'duplicate_qualified', 'qualified'];

    public const array VOID_QUALIFICATIONS = ['scope_qualified', 'unclaimed_qualified', 'never_settled_qualified',
        'stop_qualified', 'funds_qualified', 'allocation_qualified', 'timing_qualified', 'return_qualified',
        'qualified'];
    public const array VOID_METHODS = ['void_unpicked', 'bank_stop'];

    public static function qualifications(string $kind): array
    {
        return match ($kind) {
            'restore' => self::QUALIFICATIONS,
            'void_check' => self::VOID_QUALIFICATIONS,
            default => throw new InvalidArgumentException(),
        };
    }

    public static function movement(string $kind, #[\SensitiveParameter] string $reference): EntityId
    {
        self::qualifications($kind);
        return $kind === 'void_check' ? PellCashPaymentRules::checkVoidId($reference)
        : PellCashPaymentRules::restorationId($reference);
    }

    public static function voidable(#[\SensitiveParameter] array $state): void
    {
        if (
            !str_starts_with($state['payment']['method'], 'check_') || $state['failed_on'] !== null ||
            $state['check_void'] !== null || $state['restored_minor'] !== 0 ||
            $state['reissued_minor'] !== 0 || $state['program_reduced_minor'] !== 0 ||
            !in_array($state['status'], ['issued', 'received'], true)
        ) {
            throw new InvalidArgumentException(trans('Void only a genuine outstanding, uncleared original check.'));
        }
    }

    public static function action(#[\SensitiveParameter] array $a): void
    {
        $flags = self::qualifications($a['kind'] ?? '');
        LedgerSchema::keys($a, ['kind', 'movement_id', 'payment_id', 'on', 'posted_on', 'reference',
            'requirements_reference', 'qualifications', 'account_id', 'account_position', 'amount_minor',
            'asset', 'accounting', 'cash_input', 'cash_before', 'cash_after', 'allocations', 'reinstated', 'rules',
            ...($a['kind'] === 'void_check'
                ? ['unclaimed_on', 'void_method', 'policy_due_on', 'return_due_on'] : [])]);
        foreach (['movement_id', 'payment_id', 'account_id'] as $key) {
            new EntityId($a[$key]);
        }
        if (
            $a['movement_id'] !== self::movement($a['kind'], $a['reference'])->value ||
            !is_int($a['amount_minor']) || $a['amount_minor'] < 1 || $a['amount_minor'] > Money::MAX_MINOR ||
            !is_int($a['account_position']) || $a['account_position'] < 1 || $a['account_position'] >= 2000
        ) {
            throw new InvalidArgumentException();
        }
        EligibilityRules::date($a['on']);
        EligibilityRules::date($a['posted_on']);
        if ($a['kind'] === 'void_check') {
            EligibilityRules::date($a['unclaimed_on']);
            EligibilityRules::date($a['return_due_on']);
            if ($a['policy_due_on'] !== null) {
                EligibilityRules::date($a['policy_due_on']);
            }
            if (!in_array($a['void_method'], self::VOID_METHODS, true) || $a['unclaimed_on'] > $a['on']) {
                throw new InvalidArgumentException();
            }
        }
        SapRules::text($a['requirements_reference'], 200);
        LedgerSchema::account($a['asset']);
        LedgerSchema::keys($a['accounting'], ['book_id', 'book_position', 'book_event_id', 'period_id',
            'period_position', 'timezone']);
        foreach (['book_id', 'book_event_id', 'period_id'] as $key) {
            new EntityId($a['accounting'][$key]);
        }
        foreach (['book_position', 'period_position'] as $key) {
            if (!is_int($a['accounting'][$key]) || $a['accounting'][$key] < 1) {
                throw new InvalidArgumentException();
            }
        }
        new \DateTimeZone($a['accounting']['timezone']);
        LedgerSchema::keys($a['qualifications'], $flags);
        foreach ($flags as $key) {
            if ($a['qualifications'][$key] !== true) {
                throw new InvalidArgumentException(
                    trans('Qualify the actual available funds, original allocations and recovery method.')
                );
            }
        }
        $year = $a['rules']['year'] ?? null;
        if (
            !is_int($year) ||
            LedgerSchema::hash($a['rules']) !== LedgerSchema::hash(PellCashPaymentRules::catalog($year)) ||
            $a['cash_input']['reviewed_on'] !== $a['posted_on'] ||
            LedgerSchema::hash($a['cash_before']) !== LedgerSchema::hash(PellCashRules::position(
                $a['cash_input'],
                PellCashRules::catalog($year)
            ))
        ) {
            throw new InvalidArgumentException();
        }
        self::allocations($a['allocations'], false);
        self::allocations($a['reinstated'], true);
    }

    public static function allocations(#[\SensitiveParameter] array $rows, bool $empty): array
    {
        if (!array_is_list($rows) || count($rows) > 1000 || !$empty && $rows === []) {
            throw new InvalidArgumentException();
        }
        $result = [];
        foreach ($rows as $row) {
            LedgerSchema::keys($row, ['id', 'amount_minor']);
            $id = new EntityId($row['id'])->value;
            if (
                isset($result[$id]) || !is_int($row['amount_minor']) || $row['amount_minor'] < 1 ||
                $row['amount_minor'] > Money::MAX_MINOR
            ) {
                throw new InvalidArgumentException();
            }
            $result[$id] = $row['amount_minor'];
        }
        return $result;
    }

    public static function after(#[\SensitiveParameter] array $state, #[\SensitiveParameter] array $a): array
    {
        $p = $state['payment'];
        if (
            $a['payment_id'] !== $p['payment_id'] || $a['account_id'] !== $p['account_id'] ||
            $a['on'] < PellCashPaymentRules::issueOn($p) || $a['rules']['year'] !== $p['year'] ||
            $p['method'] === 'cash' ||
            $state['restored_minor'] + $state['voided_minor'] + $a['amount_minor'] > $p['amount_minor']
        ) {
            throw new InvalidArgumentException(
                trans('Recover only the genuine remaining original recipient funds.')
            );
        }
        if ($a['kind'] === 'void_check') {
            self::voidable($state);
            if (
                $a['amount_minor'] !== $p['amount_minor'] || $a['asset']['id'] !== $p['asset']['id'] ||
                $a['unclaimed_on'] < PellCashPaymentRules::issueOn($p) || $a['unclaimed_on'] > $a['on'] ||
                $a['return_due_on'] !== self::voidDeadline($state, $a['policy_due_on']) ||
                $a['void_method'] === 'void_unpicked' &&
                    ($p['method'] !== 'check_pickup' || $state['pickup_due_on'] === null ||
                    $state['received_on'] !== null)
            ) {
                throw new InvalidArgumentException(
                    trans('Retain the entire original check, asset and return deadline.')
                );
            }
        } elseif (
            $a['kind'] !== 'restore' || $state['failed_on'] === null ||
            !in_array($state['status'], ['reconciliation_required', 'restored_pending_resolution'], true)
        ) {
            throw new InvalidArgumentException(trans('Restore only actual returned funds from a failed payment.'));
        }
        $available = self::allocations($p['allocations'], false);
        foreach ($state['restorations'] as $old) {
            if ($old['movement_id'] === $a['movement_id']) {
                throw new InvalidArgumentException();
            }
            foreach (self::allocations($old['allocations'], false) as $id => $minor) {
                $available[$id] -= $minor;
            }
        }
        $allocations = self::allocations($a['allocations'], false);
        if (array_sum($allocations) !== $a['amount_minor']) {
            throw new InvalidArgumentException();
        }
        foreach ($allocations as $id => $minor) {
            if (!isset($available[$id]) || $minor > $available[$id]) {
                throw new InvalidArgumentException();
            }
        }
        $input = $a['cash_input'];
        $operation = PellCashPaymentRules::operation(new EntityId($p['payment_id']))->value;
        $found = false;
        foreach ($input['cash_payments'] as &$cash) {
            if ($cash['id'] !== $operation) {
                continue;
            }
            if (
                $cash['title_iv'] !== true || $cash['minor'] !== $p['amount_minor'] ||
                $cash['returned_minor'] !== $state['restored_minor'] + $state['voided_minor']
            ) {
                throw new InvalidArgumentException();
            }
            $cash['returned_minor'] += $a['amount_minor'];
            $found = true;
        }
        unset($cash);
        if (!$found) {
            throw new InvalidArgumentException();
        }
        $lots = array_column($input['lots'], null, 'id');
        $original = array_column($p['cash_input']['lots'], null, 'id');
        foreach (self::allocations($a['reinstated'], true) as $id => $minor) {
            if (
                !isset($allocations[$id], $original[$id]) || $minor > $allocations[$id] ||
                isset($lots[$id]) && $lots[$id]['created_on'] !== $original[$id]['created_on']
            ) {
                throw new InvalidArgumentException(trans('Reinstate only the original restored cash lots and dates.'));
            }
            $lots[$id] ??= ['id' => $id, 'created_on' => $original[$id]['created_on'], 'outstanding_minor' => 0];
            $lots[$id]['outstanding_minor'] += $minor;
        }
        $input['lots'] = array_values($lots);
        return PellCashRules::position($input, PellCashRules::catalog($p['year']));
    }

    public static function apply(#[\SensitiveParameter] array $state, #[\SensitiveParameter] array $a): array
    {
        self::action($a);
        if (LedgerSchema::hash(self::after($state, $a)) !== LedgerSchema::hash($a['cash_after'])) {
            throw new InvalidArgumentException();
        }
        if ($a['kind'] === 'void_check') {
            $state['check_void'] = $a;
            $state['voided_minor'] = $a['amount_minor'];
            $state['unclaimed_on'] = $a['unclaimed_on'];
            $state['pickup_due_on'] = null;
        } else {
            $state['restorations'][] = $a;
            $state['restored_minor'] += $a['amount_minor'];
        }
        $state['status'] = PellCashPaymentRules::dispositionStatus($state);
        $state['last_on'] = max($state['last_on'], $a['on']);
        return $state;
    }

    public static function voidDeadline(#[\SensitiveParameter] array $state, ?string $policyDue): string
    {
        $due = $state['unclaimed_due_on'] ?? throw new InvalidArgumentException();
        if ($state['pickup_due_on'] !== null) {
            $due = min($due, $state['pickup_due_on']);
        }
        if ($policyDue !== null) {
            EligibilityRules::date($policyDue);
            if (
                $policyDue < PellCashPaymentRules::issueOn($state['payment']) ||
                $policyDue > $state['unclaimed_due_on']
            ) {
                throw new InvalidArgumentException(
                    trans('An actual earlier policy deadline cannot extend the check ceiling.')
                );
            }
            $due = min($due, $policyDue);
        }
        return $due;
    }
}
