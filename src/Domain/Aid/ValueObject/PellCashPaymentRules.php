<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Brick\Math\BigInteger;
use DateTimeImmutable;
use DateTimeZone;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** Ordinary student credit-balance payments. Issue, receipt and failed delivery are distinct facts. */
final class PellCashPaymentRules
{
    public const array QUALIFICATIONS = ['scope_qualified', 'recipient_qualified', 'method_qualified',
        'funding_qualified', 'actual_payment_qualified', 'duplicate_qualified', 'qualified'];
    public const array METHODS = ['eft', 'check_mailed', 'check_pickup', 'cash'];
    public const array OUTCOMES = ['received', 'failed', 'mailed'];

    public static function catalog(int $year): array
    {
        PellCashRules::catalog($year);
        return ['year' => $year, 'edition' => 'fsa-2026-2027-student-cash-2026-12-01',
            'check_pickup_days' => 21, 'failed_attempt_days' => 45, 'unclaimed_check_days' => 240];
    }

    public static function id(#[\SensitiveParameter] string $reference): EntityId
    {
        return self::referenceId($reference, 'sis.pell.cash_allocation:');
    }

    public static function restorationId(#[\SensitiveParameter] string $reference): EntityId
    {
        return self::referenceId($reference, 'sis.pell.cash_restoration:');
    }

    public static function programReturnId(#[\SensitiveParameter] string $reference): EntityId
    {
        return self::referenceId($reference, 'sis.pell.program_return:');
    }

    public static function checkVoidId(#[\SensitiveParameter] string $reference): EntityId
    {
        return self::referenceId($reference, 'sis.pell.check_void:');
    }

    public static function issueOn(#[\SensitiveParameter] array $payment): string
    {
        return $payment['reissue']['on'] ?? $payment['posted_on'];
    }

    public static function issueTimezone(#[\SensitiveParameter] array $payment): string
    {
        return $payment['reissue']['timezone'] ?? $payment['accounting']['timezone'];
    }

    public static function returnDueOn(#[\SensitiveParameter] array $state): string
    {
        return $state['check_void']['return_due_on'] ?? $state['retry_due_on']
        ?? throw new InvalidArgumentException(trans('Qualify the actual return deadline first.'));
    }

    public static function dispositionStatus(#[\SensitiveParameter] array $s): string
    {
        if ($s['restored_minor'] + $s['voided_minor'] < $s['payment']['amount_minor']) {
            return 'reconciliation_required';
        }
        if ($s['reissued_minor'] + $s['program_reduced_minor'] < $s['payment']['amount_minor']) {
            return $s['check_void'] === null ? 'restored_pending_resolution' : 'unclaimed_pending_return';
        }
        if (PellReturnBankRules::outstanding($s) > 0) {
            return 'program_return_bank_reconciliation';
        }
        return $s['program_reduced_minor'] > 0
        ? (PellReturnCodRules::complete($s) ? 'program_returned_cod_reconciled' : 'program_returned_pending_cod')
        : 'reissued';
    }

    private static function referenceId(#[\SensitiveParameter] string $reference, string $namespace): EntityId
    {
        SapRules::text($reference, 200);
        $key = mb_strtoupper(preg_replace('/\s+/u', ' ', trim($reference)));
        return DerivedIdentity::from(new EntityId('01K7R0RPBZHV9PGY6NA4C6E1GW'), $namespace . $key);
    }

    public static function operation(EntityId $payment): EntityId
    {
        return DerivedIdentity::from($payment, 'sis.pell.recipient_cash');
    }

    public static function action(#[\SensitiveParameter] array $a): void
    {
        if (($a['kind'] ?? null) === 'reconcile_cod') {
            PellReturnCodRules::action($a);
            return;
        }
        if (in_array(($a['kind'] ?? null), PellReturnBankRules::KINDS, true)) {
            PellReturnBankRules::action($a);
            return;
        }
        if (($a['kind'] ?? null) === 'return_program') {
            PellCashProgramReturnRules::action($a);
            return;
        }
        if (($a['kind'] ?? null) === 'link_reissue') {
            PellCashReissueRules::action($a);
            return;
        }
        if (in_array(($a['kind'] ?? null), ['restore', 'void_check'], true)) {
            PellCashRestorationRules::action($a);
            return;
        }
        if (($a['kind'] ?? null) !== 'pay') {
            LedgerSchema::keys($a, ['kind', 'on', 'reference', 'qualified']);
            if (!in_array($a['kind'], self::OUTCOMES, true) || $a['qualified'] !== true) {
                throw new InvalidArgumentException();
            }
            EligibilityRules::date($a['on']);
            SapRules::text($a['reference'], 200);
            return;
        }
        LedgerSchema::keys($a, ['kind', 'payment_id', 'award_id', 'award_version', 'award_event_id', 'award_hash',
            'student_id', 'person_id', 'year',
            'source_id', 'account_id', 'account_position', 'amount_minor', 'method', 'posted_on', 'reference',
            'requirements_reference', 'qualifications', 'asset', 'accounting', 'cash_input', 'cash_before',
            'cash_after', 'allocations', 'rules', 'reissue']);
        if ($a['reissue'] !== null) {
            PellCashReissueRules::reference($a['reissue']);
        }
        foreach (
            ['payment_id', 'award_id', 'award_event_id', 'student_id', 'person_id', 'source_id',
            'account_id'] as $key
        ) {
            new EntityId($a[$key]);
        }
        if (
            !is_int($a['year']) || !is_int($a['award_version']) || $a['award_version'] < 1 ||
            !is_int($a['account_position']) || $a['account_position'] < 1 ||
            !is_int($a['amount_minor']) || $a['amount_minor'] < 1 || $a['amount_minor'] > Money::MAX_MINOR ||
            !in_array($a['method'], self::METHODS, true) || !is_string($a['award_hash']) ||
            preg_match('/^[a-f0-9]{64}$/D', $a['award_hash']) !== 1 ||
            $a['payment_id'] !== self::id($a['reference'])->value ||
            LedgerSchema::hash($a['rules']) !== LedgerSchema::hash(self::catalog($a['year']))
        ) {
            throw new InvalidArgumentException();
        }
        EligibilityRules::date($a['posted_on']);
        SapRules::text($a['requirements_reference'], 200);
        LedgerSchema::keys($a['qualifications'], self::QUALIFICATIONS);
        foreach (self::QUALIFICATIONS as $flag) {
            if ($a['qualifications'][$flag] !== true) {
                throw new InvalidArgumentException(
                    trans('Qualify every actual recipient, method and cash requirement.')
                );
            }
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
        new DateTimeZone($a['accounting']['timezone']);
        if (
            $a['cash_input']['reviewed_on'] !== $a['posted_on'] ||
            LedgerSchema::hash(PellCashRules::position($a['cash_input'], PellCashRules::catalog($a['year']))) !==
                LedgerSchema::hash($a['cash_before']) ||
            LedgerSchema::hash(self::after($a)) !== LedgerSchema::hash($a['cash_after'])
        ) {
            throw new InvalidArgumentException();
        }
    }

    public static function after(#[\SensitiveParameter] array $a): array
    {
        $rules = PellCashRules::catalog($a['year']);
        $before = PellCashRules::position($a['cash_input'], $rules);
        if (
            $before['status'] === 'reconciliation_required' ||
            BigInteger::of($before['outstanding_minor'])->isLessThan($a['amount_minor'])
        ) {
            throw new InvalidArgumentException(trans('Pay only the actual qualified outstanding Title IV cash.'));
        }
        if (
            !is_array($a['allocations']) || !array_is_list($a['allocations']) ||
            $a['allocations'] === [] || count($a['allocations']) > 1000
        ) {
            throw new InvalidArgumentException();
        }
        $lots = array_column($a['cash_input']['lots'], null, 'id');
        $seen = [];
        $sum = 0;
        foreach ($a['allocations'] as $row) {
            LedgerSchema::keys($row, ['id', 'amount_minor']);
            $id = new EntityId($row['id'])->value;
            if (
                isset($seen[$id]) || !isset($lots[$id]) || !is_int($row['amount_minor']) || $row['amount_minor'] < 1 ||
                $row['amount_minor'] > $lots[$id]['outstanding_minor']
            ) {
                throw new InvalidArgumentException(trans('Allocate the exact payment to genuine remaining cash lots.'));
            }
            $seen[$id] = true;
            $sum += $row['amount_minor'];
            $lots[$id]['outstanding_minor'] -= $row['amount_minor'];
        }
        if ($sum !== $a['amount_minor']) {
            throw new InvalidArgumentException();
        }
        $input = $a['cash_input'];
        $input['lots'] = array_values(array_filter($lots, static fn(array $l): bool => $l['outstanding_minor'] > 0));
        $input['cash_payments'][] = ['id' => self::operation(new EntityId($a['payment_id']))->value,
            'minor' => $a['amount_minor'], 'returned_minor' => 0, 'title_iv' => true];
        return PellCashRules::position($input, $rules);
    }

    public static function apply(#[\SensitiveParameter] ?array $state, #[\SensitiveParameter] array $a): array
    {
        self::action($a);
        if ($state === null) {
            if ($a['kind'] !== 'pay') {
                throw new InvalidArgumentException();
            }
            $date = new DateTimeImmutable(self::issueOn($a), new DateTimeZone('UTC'));
            $ceiling = $a['reissue']['unclaimed_due_on'] ?? null;
            if ($ceiling === null && str_starts_with($a['method'], 'check_')) {
                $ceiling = $date->modify('+' . $a['rules']['unclaimed_check_days'] . ' days')->format('Y-m-d');
            }
            return ['payment' => $a, 'status' => $a['method'] === 'cash' ? 'received' : 'issued',
                'received_on' => $a['method'] === 'cash' ? self::issueOn($a) : null, 'failed_on' => null,
                'pickup_due_on' => $a['method'] === 'check_pickup'
                    ? $date->modify('+' . $a['rules']['check_pickup_days'] . ' days')->format('Y-m-d') : null,
                'unclaimed_due_on' => $ceiling,
                'retry_due_on' => null, 'last_on' => self::issueOn($a), 'restorations' => [], 'restored_minor' => 0,
                'reissues' => [], 'reissued_minor' => 0, 'program_returns' => [], 'program_reduced_minor' => 0,
                'check_void' => null, 'voided_minor' => 0, 'unclaimed_on' => null, 'return_bank_actions' => [],
                'cod_reconciliations' => []];
        }
        if ($a['kind'] === 'reconcile_cod') {
            return PellReturnCodRules::apply($state, $a);
        }
        if (in_array($a['kind'], PellReturnBankRules::KINDS, true)) {
            return PellReturnBankRules::apply($state, $a);
        }
        if ($a['kind'] === 'return_program') {
            return PellCashProgramReturnRules::apply($state, $a);
        }
        if ($a['kind'] === 'link_reissue') {
            return PellCashReissueRules::apply($state, $a);
        }
        if (in_array($a['kind'], ['restore', 'void_check'], true)) {
            return PellCashRestorationRules::apply($state, $a);
        }
        if (
            $a['kind'] === 'pay' || $a['on'] < $state['last_on'] ||
            ($state['status'] !== 'issued' && !($a['kind'] === 'failed' && $state['status'] === 'received' &&
                $state['payment']['method'] !== 'cash'))
        ) {
            throw new InvalidArgumentException(trans('Review the actual outstanding payment before a later outcome.'));
        }
        if ($a['kind'] === 'received') {
            $state['status'] = 'received';
            $state['received_on'] = $a['on'];
            $state['pickup_due_on'] = null;
        } elseif ($a['kind'] === 'failed') {
            $state['status'] = 'reconciliation_required';
            $state['failed_on'] = $a['on'];
            $due = (new DateTimeImmutable($a['on'], new DateTimeZone('UTC')))
                ->modify('+' . $state['payment']['rules']['failed_attempt_days'] . ' days')->format('Y-m-d');
            $state['retry_due_on'] = $state['unclaimed_due_on'] === null ? $due : min($due, $state['unclaimed_due_on']);
        } else {
            if ($state['payment']['method'] !== 'check_pickup' || $state['pickup_due_on'] === null) {
                throw new InvalidArgumentException();
            }
            $state['pickup_due_on'] = null;
        }
        $state['last_on'] = $a['on'];
        return $state;
    }
}
