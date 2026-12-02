<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\LedgerLine;
use Domain\Finance\ValueObject\JournalId;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** Bank attempts conserve the original local Pell reduction; they never credit a student again. */
final class PellReturnBankRules
{
    public const array KINDS = ['return_bank_settled', 'return_bank_failed',
        'return_bank_recovered', 'return_bank_retry'];
    public const array OBSERVATION_FLAGS = ['source_qualified', 'actual_outcome_qualified',
        'ownership_qualified', 'qualified'];
    public const array RECOVERY_FLAGS = ['source_qualified', 'failure_qualified', 'funds_qualified',
        'allocation_qualified', 'duplicate_qualified', 'qualified'];
    public const array RETRY_FLAGS = ['source_qualified', 'program_year_qualified', 'funds_qualified',
        'actual_return_qualified', 'allocation_qualified', 'timing_qualified', 'cod_qualified', 'qualified'];
    public const array METHODS = ['bank_return', 'never_debited'];

    public static function flags(#[\SensitiveParameter] string $kind): array
    {
        return match ($kind) {
            'return_bank_settled', 'return_bank_failed' => self::OBSERVATION_FLAGS,
            'return_bank_recovered' => self::RECOVERY_FLAGS,
            'return_bank_retry' => self::RETRY_FLAGS,
            default => throw new InvalidArgumentException(),
        };
    }

    public static function financial(#[\SensitiveParameter] string $kind): bool
    {
        self::flags($kind);
        return in_array($kind, ['return_bank_recovered', 'return_bank_retry'], true);
    }

    public static function movement(string $kind, #[\SensitiveParameter] string $reference, ?string $method): EntityId
    {
        if ($kind === 'return_bank_retry') {
            return PellCashPaymentRules::programReturnId($reference);
        }
        if ($kind === 'return_bank_recovered' && in_array($method, self::METHODS, true)) {
            return PellCashPaymentRules::restorationId($reference);
        }
        throw new InvalidArgumentException();
    }

    public static function journalId(#[\SensitiveParameter] array $a): JournalId
    {
        $id = self::movement($a['kind'], $a['reference'], $a['method'] ?? null);
        return $a['kind'] === 'return_bank_retry' ? PellCashReceipt::programReturnJournalId($id)
        : PellCashReceipt::restorationJournalId($id);
    }

    public static function catalog(int $year): array
    {
        PellCashRules::catalog($year);
        return ['year' => $year, 'edition' => 'fsa-2026-2027-pell-return-bank-2026-12-01'];
    }

    public static function rows(#[\SensitiveParameter] array $rows, bool $retry, bool $rich): void
    {
        if (!array_is_list($rows) || $rows === [] || count($rows) > ($retry ? 128 : 63)) {
            throw new InvalidArgumentException();
        }
        $seen = [];
        foreach ($rows as $r) {
            if (
                !is_array($r) || !is_string($r['credit_id'] ?? null) ||
                ($retry && !is_string($r['recovery_id'] ?? null))
            ) {
                throw new InvalidArgumentException();
            }
            LedgerSchema::keys($r, ['credit_id', 'amount_minor', ...($retry ? ['recovery_id'] : []),
                ...($rich ? ['counterpart'] : [])]);
            new EntityId($r['credit_id']);
            if ($retry) {
                new EntityId($r['recovery_id']);
            }
            $key = ($r['recovery_id'] ?? '') . ':' . $r['credit_id'];
            if (
                isset($seen[$key]) || !is_int($r['amount_minor']) ||
                $r['amount_minor'] < 1 || $r['amount_minor'] > 99999999
            ) {
                throw new InvalidArgumentException();
            }
            $seen[$key] = true;
            if ($rich) {
                LedgerSchema::account($r['counterpart']);
            }
        }
    }

    public static function action(#[\SensitiveParameter] array $a): void
    {
        $kind = $a['kind'] ?? '';
        $financial = self::financial($kind);
        LedgerSchema::keys($a, ['kind', 'payment_id', 'return_id', 'attempt_id', 'on', 'timezone', 'reference',
            'qualifications', 'rules', ...($financial ? ['movement_id', 'journal_id', 'posted_on', 'amount_minor',
                'asset', 'accounting', 'allocations', 'requirements_reference'] : []),
            ...($kind === 'return_bank_recovered' ? ['method'] : []),
            ...($kind === 'return_bank_retry' ? ['transfer_reference', 'grant_reference',
                'return_due_on', 'timeliness'] : [])]);
        foreach (['payment_id', 'return_id', 'attempt_id'] as $key) {
            new EntityId($a[$key]);
        }
        EligibilityRules::date($a['on']);
        new \DateTimeZone($a['timezone']);
        SapRules::text($a['reference'], 200);
        if (LedgerSchema::hash($a['rules']) !== LedgerSchema::hash(self::catalog($a['rules']['year']))) {
            throw new InvalidArgumentException();
        }
        LedgerSchema::keys($a['qualifications'], self::flags($kind));
        foreach (self::flags($kind) as $key) {
            if ($a['qualifications'][$key] !== true) {
                throw new InvalidArgumentException(trans('Qualify the genuine bank outcome and original return.'));
            }
        }
        if (!$financial) {
            return;
        }
        if ($kind === 'return_bank_recovered' && !in_array($a['method'], self::METHODS, true)) {
            throw new InvalidArgumentException();
        }
        if (
            $a['movement_id'] !== self::movement($kind, $a['reference'], $a['method'] ?? null)->value ||
            $a['journal_id'] !== (string) self::journalId($a) || !is_int($a['amount_minor']) ||
            $a['amount_minor'] < 1 || $a['amount_minor'] > 99999999
        ) {
            throw new InvalidArgumentException();
        }
        EligibilityRules::date($a['posted_on']);
        SapRules::text($a['requirements_reference'], 200);
        LedgerSchema::account($a['asset']);
        self::rows($a['allocations'], $kind === 'return_bank_retry', true);
        if (array_sum(array_column($a['allocations'], 'amount_minor')) !== $a['amount_minor']) {
            throw new InvalidArgumentException();
        }
        LedgerSchema::keys($a['accounting'], ['book_id', 'book_position', 'book_event_id',
            'period_id', 'period_position', 'timezone']);
        foreach (['book_id', 'book_event_id', 'period_id'] as $key) {
            new EntityId($a['accounting'][$key]);
        }
        foreach (['book_position', 'period_position'] as $key) {
            if (!is_int($a['accounting'][$key]) || $a['accounting'][$key] < 1) {
                throw new InvalidArgumentException();
            }
        }
        new \DateTimeZone($a['accounting']['timezone']);
        foreach ($a['allocations'] as $r) {
            if ($r['counterpart']['id'] === $a['asset']['id']) {
                throw new InvalidArgumentException();
            }
        }
        if ($kind === 'return_bank_retry') {
            SapRules::text($a['transfer_reference'], 200);
            SapRules::text($a['grant_reference'], 200);
            EligibilityRules::date($a['return_due_on']);
            if (
                $a['attempt_id'] !== $a['movement_id'] ||
                $a['timeliness'] !== ($a['on'] > $a['return_due_on'] ? 'late' : 'within_window')
            ) {
                throw new InvalidArgumentException();
            }
        }
    }

    private static function attempt(#[\SensitiveParameter] array $a, #[\SensitiveParameter] array $credits): array
    {
        return ['id' => $a['movement_id'], 'on' => $a['on'], 'amount_minor' => $a['amount_minor'],
            'asset' => $a['asset'], 'settled_on' => $a['settled_on'] ?? null, 'failed_on' => null,
            'recovered_minor' => 0, 'remaining' => $credits, 'never_debited' => false];
    }

    public static function timeline(#[\SensitiveParameter] array $s): array
    {
        $returns = [];
        foreach ($s['program_returns'] as $a) {
            $credits = array_column($a['credit_allocations'], 'amount_minor', 'id');
            $returns[$a['movement_id']] = ['original' => $a,
                'attempts' => [$a['movement_id'] => self::attempt($a, $credits)], 'recoveries' => []];
        }
        foreach ($s['return_bank_actions'] as $a) {
            self::update($returns, $s['payment'], $a);
        }
        return $returns;
    }

    private static function update(
        #[\SensitiveParameter] array &$returns,
        #[\SensitiveParameter] array $payment,
        #[\SensitiveParameter] array $a
    ): void {
        if (
            !isset($returns[$a['return_id']]) || $a['payment_id'] !== $payment['payment_id'] ||
            $a['rules']['year'] !== $payment['year'] || $a['timezone'] !== PellCashPaymentRules::issueTimezone($payment)
        ) {
            throw new InvalidArgumentException(trans('Retain the genuine original Pell return and timezone.'));
        }
        $r = &$returns[$a['return_id']];
        if ($a['kind'] === 'return_bank_retry') {
            if (
                isset($r['attempts'][$a['attempt_id']]) ||
                $a['grant_reference'] !== $r['original']['grant_reference'] ||
                $a['return_due_on'] !== $r['original']['return_due_on']
            ) {
                throw new InvalidArgumentException();
            }
            $credits = [];
            foreach ($a['allocations'] as $row) {
                if (!isset($r['recoveries'][$row['recovery_id']])) {
                    throw new InvalidArgumentException();
                }
                $old = &$r['recoveries'][$row['recovery_id']];
                if (
                    $old['on'] > $a['on'] ||
                    $row['amount_minor'] > ($old['unused'][$row['credit_id']] ?? 0)
                ) {
                    throw new InvalidArgumentException(
                        trans('Retry only genuinely available unused original bank funds.')
                    );
                }
                self::counterpart($r['original'], $row);
                $old['unused'][$row['credit_id']] -= $row['amount_minor'];
                $credits[$row['credit_id']] = ($credits[$row['credit_id']] ?? 0) + $row['amount_minor'];
                unset($old);
            }
            $r['attempts'][$a['attempt_id']] = self::attempt($a, $credits);
            return;
        }
        if (!isset($r['attempts'][$a['attempt_id']])) {
            throw new InvalidArgumentException(trans('Select an actual return attempt.'));
        }
        $attempt = &$r['attempts'][$a['attempt_id']];
        if ($a['on'] < $attempt['on']) {
            throw new InvalidArgumentException();
        }
        if ($a['kind'] === 'return_bank_settled') {
            if (
                $attempt['settled_on'] !== null || $attempt['never_debited'] ||
                $attempt['failed_on'] !== null && $a['on'] > $attempt['failed_on']
            ) {
                throw new InvalidArgumentException(
                    trans('Reconcile the existing bank settlement or contrary evidence.')
                );
            }
            foreach ($r['recoveries'] as $old) {
                if ($old['attempt_id'] === $a['attempt_id'] && $a['on'] > $old['on']) {
                    throw new InvalidArgumentException();
                }
            }
            $attempt['settled_on'] = $a['on'];
        } elseif ($a['kind'] === 'return_bank_failed') {
            if (
                $attempt['failed_on'] !== null ||
                $attempt['settled_on'] !== null && $a['on'] < $attempt['settled_on']
            ) {
                throw new InvalidArgumentException(trans('Retain the actual bank rejection and earlier settlement.'));
            }
            $attempt['failed_on'] = $a['on'];
        } else {
            if (
                $attempt['failed_on'] === null || $a['on'] < $attempt['failed_on'] ||
                isset($r['recoveries'][$a['movement_id']]) ||
                $a['method'] === 'never_debited' && ($attempt['settled_on'] !== null ||
                    $a['asset']['id'] !== $attempt['asset']['id'])
            ) {
                throw new InvalidArgumentException(
                    trans('Recover only verified failed-attempt funds by their actual method.')
                );
            }
            $amounts = [];
            foreach ($a['allocations'] as $row) {
                self::counterpart($r['original'], $row);
                if ($row['amount_minor'] > ($attempt['remaining'][$row['credit_id']] ?? 0)) {
                    throw new InvalidArgumentException();
                }
                $attempt['remaining'][$row['credit_id']] -= $row['amount_minor'];
                $amounts[$row['credit_id']] = $row['amount_minor'];
            }
            $attempt['recovered_minor'] += $a['amount_minor'];
            $attempt['never_debited'] = $attempt['never_debited'] || $a['method'] === 'never_debited';
            $r['recoveries'][$a['movement_id']] = ['id' => $a['movement_id'], 'attempt_id' => $a['attempt_id'],
                'on' => $a['on'], 'method' => $a['method'], 'unused' => $amounts];
        }
    }

    private static function counterpart(#[\SensitiveParameter] array $original, #[\SensitiveParameter] array $row): void
    {
        $credit = array_find(
            $original['credit_allocations'],
            static fn(array $c): bool => $c['id'] === $row['credit_id']
        );
        if (
            $credit === null ||
            LedgerSchema::hash($credit['counterpart']) !== LedgerSchema::hash($row['counterpart'])
        ) {
            throw new InvalidArgumentException(trans('Retain the actual original Pell liability allocation.'));
        }
    }

    public static function apply(#[\SensitiveParameter] array $s, #[\SensitiveParameter] array $a): array
    {
        self::action($a);
        $returns = self::timeline($s);
        self::update($returns, $s['payment'], $a);
        $s['return_bank_actions'][] = $a;
        $s['last_on'] = max($s['last_on'], $a['on']);
        $s['status'] = PellCashPaymentRules::dispositionStatus($s);
        return $s;
    }

    public static function summary(#[\SensitiveParameter] array $return): array
    {
        $current = $settled = $failed = $held = 0;
        $attempts = [];
        foreach ($return['attempts'] as $a) {
            if ($a['failed_on'] === null) {
                $current += $a['amount_minor'];
                $settled += $a['settled_on'] === null ? 0 : $a['amount_minor'];
            } else {
                $failed += $a['amount_minor'] - $a['recovered_minor'];
            }
            $attempts[] = array_intersect_key($a, array_flip(['id', 'on', 'amount_minor', 'settled_on',
                'failed_on', 'recovered_minor', 'never_debited']));
        }
        foreach ($return['recoveries'] as $r) {
            $held += array_sum($r['unused']);
        }
        if ($current + $failed + $held !== $return['original']['amount_minor']) {
            throw new InvalidArgumentException();
        }
        return ['current_attempt_minor' => $current, 'settled_minor' => $settled,
            'failed_unrecovered_minor' => $failed, 'held_minor' => $held, 'attempts' => $attempts];
    }

    public static function outstanding(#[\SensitiveParameter] array $s): int
    {
        $result = 0;
        foreach (self::timeline($s) as $return) {
            $summary = self::summary($return);
            $result += $summary['failed_unrecovered_minor'] + $summary['held_minor'];
        }
        return $result;
    }

    public static function lines(#[\SensitiveParameter] array $a): array
    {
        $sign = $a['kind'] === 'return_bank_recovered' ? 1 : -1;
        $liabilities = [];
        foreach ($a['allocations'] as $r) {
            $id = $r['counterpart']['id'];
            $liabilities[$id] = ($liabilities[$id] ?? 0) + $r['amount_minor'];
        }
        ksort($liabilities);
        $lines = [new LedgerLine(new EntityId($a['asset']['id']), new Money($sign * $a['amount_minor'], 'USD'))];
        foreach ($liabilities as $id => $minor) {
            $lines[] = new LedgerLine(new EntityId($id), new Money(-$sign * $minor, 'USD'));
        }
        return $lines;
    }

    public static function accounting(#[\SensitiveParameter] array $a, string $event): array
    {
        return ['book_id' => $a['accounting']['book_id'], 'period_id' => $a['accounting']['period_id'],
            'configuration_event_id' => $a['accounting']['book_event_id'],
            'source' => ['kind' => 'pell_return_bank', 'payment_id' => $a['payment_id'], 'event_id' => $event]];
    }

    public static function journalReference(#[\SensitiveParameter] array $a): string
    {
        return 'PELL.BANK.' . $a['movement_id'];
    }
}
