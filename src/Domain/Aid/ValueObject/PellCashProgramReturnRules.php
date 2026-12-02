<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Brick\Math\BigInteger;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** Actual school/program/year G5 allocations reduce genuine Pell credits; COD remains independent. */
final class PellCashProgramReturnRules
{
    public const array QUALIFICATIONS = ['scope_qualified', 'program_year_qualified', 'source_qualified',
        'funds_qualified', 'actual_return_qualified', 'allocation_qualified', 'timing_qualified',
        'cod_qualified', 'qualified'];

    public static function catalog(int $year): array
    {
        PellCashRules::catalog($year);
        return ['year' => $year, 'edition' => 'fsa-2026-2027-pell-cash-return-2026-12-01', 'cod_required' => true];
    }

    public static function credits(#[\SensitiveParameter] array $rows): array
    {
        if (!array_is_list($rows) || $rows === [] || count($rows) > 63) {
            throw new InvalidArgumentException();
        }
        $seen = [];
        foreach ($rows as $r) {
            LedgerSchema::keys($r, ['id', 'amount_minor', 'original_minor', 'counterpart']);
            new EntityId($r['id']);
            LedgerSchema::account($r['counterpart']);
            if (
                isset($seen[$r['id']]) || !is_int($r['amount_minor']) || $r['amount_minor'] < 1 ||
                !is_int($r['original_minor']) || $r['original_minor'] < $r['amount_minor'] ||
                $r['original_minor'] > 99999999
            ) {
                throw new InvalidArgumentException();
            }
            $seen[$r['id']] = $r['amount_minor'];
        }
        return $seen;
    }

    public static function action(#[\SensitiveParameter] array $a): void
    {
        LedgerSchema::keys($a, ['kind', 'movement_id', 'payment_id', 'on', 'settled_on', 'posted_on', 'reference',
            'transfer_reference', 'grant_reference', 'requirements_reference', 'qualifications', 'account_id',
            'account_position', 'amount_minor', 'asset', 'accounting', 'cash_input', 'cash_before', 'cash_after',
            'allocations', 'credit_allocations', 'return_due_on', 'timeliness', 'rules']);
        foreach (['movement_id', 'payment_id', 'account_id'] as $key) {
            new EntityId($a[$key]);
        }
        foreach (['on', 'posted_on', 'return_due_on'] as $key) {
            EligibilityRules::date($a[$key]);
        }
        if ($a['settled_on'] !== null) {
            EligibilityRules::date($a['settled_on']);
            if ($a['settled_on'] < $a['on']) {
                throw new InvalidArgumentException();
            }
        }
        foreach (['transfer_reference', 'grant_reference', 'requirements_reference'] as $key) {
            SapRules::text($a[$key], 200);
        }
        if (
            $a['kind'] !== 'return_program' ||
            $a['movement_id'] !== PellCashPaymentRules::programReturnId($a['reference'])->value ||
            !is_int($a['amount_minor']) || $a['amount_minor'] < 1 || $a['amount_minor'] > 99999999 ||
            !is_int($a['account_position']) || $a['account_position'] < 1 || $a['account_position'] >= 2000 ||
            $a['timeliness'] !== ($a['on'] > $a['return_due_on'] ? 'late' : 'within_window') ||
            LedgerSchema::hash($a['rules']) !== LedgerSchema::hash(self::catalog($a['rules']['year'])) ||
            array_sum(self::credits($a['credit_allocations'])) !== $a['amount_minor']
        ) {
            throw new InvalidArgumentException();
        }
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
        LedgerSchema::keys($a['qualifications'], self::QUALIFICATIONS);
        foreach (self::QUALIFICATIONS as $key) {
            if ($a['qualifications'][$key] !== true) {
                throw new InvalidArgumentException(
                    trans('Qualify the actual Pell program return and original sources.')
                );
            }
        }
        if (
            $a['cash_input']['reviewed_on'] !== $a['posted_on'] ||
            LedgerSchema::hash(PellCashRules::position(
                $a['cash_input'],
                PellCashRules::catalog($a['rules']['year'])
            )) !==
                LedgerSchema::hash($a['cash_before'])
        ) {
            throw new InvalidArgumentException();
        }
        PellCashRestorationRules::allocations($a['allocations'], false);
    }

    public static function after(#[\SensitiveParameter] array $s, #[\SensitiveParameter] array $a): array
    {
        $p = $s['payment'];
        if (
            $a['payment_id'] !== $p['payment_id'] || $a['account_id'] !== $p['account_id'] ||
            $a['rules']['year'] !== $p['year'] || $s['failed_on'] === null && $s['check_void'] === null ||
            $a['on'] < PellCashPaymentRules::issueOn($p) ||
            $a['return_due_on'] !== PellCashPaymentRules::returnDueOn($s) ||
            !in_array($s['status'], ['reconciliation_required', 'restored_pending_resolution',
                'unclaimed_pending_return'], true)
        ) {
            throw new InvalidArgumentException(
                trans('Return only genuine unused available funds from the original recipient payment.')
            );
        }
        $before = PellCashRules::position($a['cash_input'], PellCashRules::catalog($p['year']));
        if (
            $before['status'] === 'reconciliation_required' ||
            BigInteger::of($before['outstanding_minor'])->isLessThan($a['amount_minor'])
        ) {
            throw new InvalidArgumentException(trans('Qualify the actual unclaimed Title IV cash before this return.'));
        }
        $available = PellCashReissueRules::available($s, $a['on']);
        $allocations = PellCashRestorationRules::allocations($a['allocations'], false);
        if (array_sum($allocations) !== $a['amount_minor']) {
            throw new InvalidArgumentException();
        }
        $input = $a['cash_input'];
        $lots = array_column($input['lots'], null, 'id');
        $original = array_column($p['cash_before']['lots'], null, 'id');
        foreach ($allocations as $id => $minor) {
            if (
                $minor > ($available[$id] ?? 0) || !isset($lots[$id], $original[$id]) ||
                $lots[$id]['created_on'] !== $original[$id]['created_on'] ||
                $minor > $lots[$id]['outstanding_minor']
            ) {
                throw new InvalidArgumentException(trans('Allocate only genuine unused restored original cash.'));
            }
            $lots[$id]['outstanding_minor'] -= $minor;
        }
        $input['lots'] = array_values(array_filter($lots, static fn(array $r): bool => $r['outstanding_minor'] > 0));
        self::credits($a['credit_allocations']);
        foreach ($a['credit_allocations'] as $r) {
            $id = PellReceipt::forAction(new EntityId($r['id']))->value;
            $found = false;
            foreach ($input['credits'] as &$credit) {
                if ($credit['id'] !== $id) {
                    continue;
                }
                if (
                    $credit['title_iv'] !== true || $credit['minor'] !== $r['original_minor'] ||
                    $credit['reversed_minor'] + $r['amount_minor'] > $credit['minor']
                ) {
                    throw new InvalidArgumentException();
                }
                $credit['reversed_minor'] += $r['amount_minor'];
                $found = true;
            }
            unset($credit);
            if (!$found) {
                throw new InvalidArgumentException(trans('Reduce only the actual protected original Pell credit.'));
            }
        }
        return PellCashRules::position($input, PellCashRules::catalog($p['year']));
    }

    public static function apply(#[\SensitiveParameter] array $s, #[\SensitiveParameter] array $a): array
    {
        self::action($a);
        if (
            LedgerSchema::hash(self::after($s, $a)) !== LedgerSchema::hash($a['cash_after']) ||
            in_array($a['movement_id'], array_column($s['program_returns'], 'movement_id'), true)
        ) {
            throw new InvalidArgumentException();
        }
        $s['program_returns'][] = $a;
        $s['program_reduced_minor'] += $a['amount_minor'];
        $s['status'] = PellCashPaymentRules::dispositionStatus($s);
        $s['last_on'] = max($s['last_on'], $a['on']);
        return $s;
    }
}
