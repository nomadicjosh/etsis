<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** A dated reconciliation of an original local reduction with independently accepted COD records. */
final class PellReturnCodRules
{
    public const array FLAGS = ['scope_qualified', 'source_qualified', 'inventory_qualified',
        'report_qualified', 'net_qualified', 'bank_separate_qualified', 'qualified'];

    public static function input(#[\SensitiveParameter] array $input): void
    {
        LedgerSchema::keys($input, ['return_id', 'report_ids', 'reference', 'qualifications']);
        new EntityId($input['return_id']);
        SapRules::text($input['reference'], 200);
        if (
            !is_array($input['report_ids']) || !array_is_list($input['report_ids']) ||
            $input['report_ids'] === [] || count($input['report_ids']) > 20 ||
            count(array_unique($input['report_ids'], SORT_REGULAR)) !== count($input['report_ids'])
        ) {
            throw new InvalidArgumentException();
        }
        foreach ($input['report_ids'] as $id) {
            new EntityId($id);
        }
        LedgerSchema::keys($input['qualifications'], self::FLAGS);
        foreach (self::FLAGS as $key) {
            if ($input['qualifications'][$key] !== true) {
                throw new InvalidArgumentException(trans('Qualify the original return and independently accepted COD ' .
                    'records.'));
            }
        }
    }

    public static function groups(#[\SensitiveParameter] array $groups): void
    {
        if (!array_is_list($groups) || $groups === [] || count($groups) > 20) {
            throw new InvalidArgumentException();
        }
        $numbers = $credits = [];
        foreach ($groups as $g) {
            LedgerSchema::keys($g, ['report', 'source_kind', 'file_id', 'number', 'sequence', 'credit_ids',
                'disbursed_on',
                'gross_minor', 'reduced_minor', 'amount_minor', 'return_minor']);
            FederalExchangeRules::position($g['report']);
            new EntityId($g['file_id']);
            EligibilityRules::date($g['disbursed_on']);
            if (
                !is_int($g['number']) || $g['number'] < 1 || $g['number'] > 20 || isset($numbers[$g['number']]) ||
                !in_array($g['source_kind'], ['school', 'web'], true) ||
                !is_int($g['sequence']) ||
                ($g['source_kind'] === 'school' && ($g['sequence'] < 1 || $g['sequence'] > 65 ||
                    $g['file_id'] !== $g['report']['id'])) ||
                ($g['source_kind'] === 'web' && ($g['sequence'] < 66 || $g['sequence'] > 90 ||
                    $g['file_id'] === $g['report']['id'])) ||
                !is_int($g['gross_minor']) || $g['gross_minor'] < 1 || $g['gross_minor'] > 99999999 ||
                !is_int($g['reduced_minor']) || $g['reduced_minor'] < 1 ||
                $g['amount_minor'] !== $g['gross_minor'] - $g['reduced_minor'] || $g['amount_minor'] < 0 ||
                !is_int($g['return_minor']) || $g['return_minor'] < 1 || $g['return_minor'] > $g['reduced_minor'] ||
                !is_array($g['credit_ids']) || !array_is_list($g['credit_ids']) || $g['credit_ids'] === [] ||
                count($g['credit_ids']) > 63
            ) {
                throw new InvalidArgumentException();
            }
            $numbers[$g['number']] = true;
            foreach ($g['credit_ids'] as $id) {
                new EntityId($id);
                if (isset($credits[$id])) {
                    throw new InvalidArgumentException();
                }
                $credits[$id] = true;
            }
        }
    }

    public static function action(#[\SensitiveParameter] array $a): void
    {
        LedgerSchema::keys($a, ['kind', 'payment_id', 'return_id', 'on', 'reference', 'qualifications',
            'return_source', 'basis', 'groups']);
        if ($a['kind'] !== 'reconcile_cod') {
            throw new InvalidArgumentException();
        }
        new EntityId($a['payment_id']);
        EligibilityRules::date($a['on']);
        self::input(['return_id' => $a['return_id'], 'reference' => $a['reference'],
            'qualifications' => $a['qualifications'], 'report_ids' => array_column($a['groups'], 'file_id')]);
        self::groups($a['groups']);
        FederalExchangeRules::position($a['return_source']);
        LedgerSchema::keys($a['basis'], ['parent', 'payment', 'financial_hash', 'peer_hash', 'other_cash_hash']);
        foreach (['parent', 'payment'] as $key) {
            FederalExchangeRules::position($a['basis'][$key]);
        }
        foreach (['financial_hash', 'peer_hash', 'other_cash_hash'] as $key) {
            if (!is_string($a['basis'][$key]) || preg_match('/^[a-f0-9]{64}$/D', $a['basis'][$key]) !== 1) {
                throw new InvalidArgumentException();
            }
        }
    }

    public static function apply(#[\SensitiveParameter] array $s, #[\SensitiveParameter] array $a): array
    {
        self::action($a);
        $original = array_find(
            $s['program_returns'],
            static fn(array $r): bool => $r['movement_id'] === $a['return_id']
        );
        if (
            $original === null ||
            $a['payment_id'] !== $s['payment']['payment_id'] || $a['return_source']['id'] !== $a['payment_id'] ||
            $a['basis']['payment']['id'] !== $a['payment_id'] ||
            $a['basis']['parent']['id'] !== $s['payment']['award_id'] ||
            $a['basis']['payment']['source_hash'] !== LedgerSchema::hash($s) ||
            $a['return_source']['source_hash'] !== LedgerSchema::hash($original) || $a['on'] < $original['on'] ||
            array_sum(array_column($a['groups'], 'return_minor')) !== $original['amount_minor']
        ) {
            throw new InvalidArgumentException(
                trans('Retain the genuine original Pell reduction and its complete COD coverage.')
            );
        }
        $s['cod_reconciliations'][] = $a;
        $s['status'] = PellCashPaymentRules::dispositionStatus($s);
        return $s;
    }

    public static function recorded(#[\SensitiveParameter] array $s, string $returnId): ?array
    {
        $rows = array_values(array_filter(
            $s['cod_reconciliations'],
            static fn(array $a): bool => $a['return_id'] === $returnId
        ));
        return $rows === [] ? null : $rows[count($rows) - 1];
    }

    public static function complete(#[\SensitiveParameter] array $s): bool
    {
        foreach ($s['program_returns'] as $return) {
            if (self::recorded($s, $return['movement_id']) === null) {
                return false;
            }
        }
        return $s['program_returns'] !== [];
    }
}
