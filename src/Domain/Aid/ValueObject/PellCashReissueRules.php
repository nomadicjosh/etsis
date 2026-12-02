<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** A new actual payment consumes settled restored allocations without erasing its predecessor. */
final class PellCashReissueRules
{
    public const array QUALIFICATIONS = ['predecessor_qualified', 'settlement_qualified', 'allocation_qualified',
        'deadline_qualified', 'qualified'];

    public static function reference(#[\SensitiveParameter] array $r): void
    {
        LedgerSchema::keys($r, ['payment_id', 'version', 'event_id', 'state_hash', 'on', 'retry_due_on',
            'unclaimed_due_on', 'qualifications', 'timezone']);
        new EntityId($r['payment_id']);
        new EntityId($r['event_id']);
        if (
            !is_int($r['version']) || $r['version'] < 1 || $r['version'] >= 32 ||
            !is_string($r['state_hash']) || preg_match('/^[a-f0-9]{64}$/D', $r['state_hash']) !== 1
        ) {
            throw new InvalidArgumentException();
        }
        EligibilityRules::date($r['retry_due_on']);
        EligibilityRules::date($r['on']);
        new \DateTimeZone($r['timezone']);
        if ($r['unclaimed_due_on'] !== null) {
            EligibilityRules::date($r['unclaimed_due_on']);
        }
        LedgerSchema::keys($r['qualifications'], self::QUALIFICATIONS);
        foreach (self::QUALIFICATIONS as $key) {
            if ($r['qualifications'][$key] !== true) {
                throw new InvalidArgumentException(trans('Qualify the original failed payment and actual reissue.'));
            }
        }
    }

    public static function available(#[\SensitiveParameter] array $s, ?string $on = null): array
    {
        $amounts = [];
        $recoveries = $s['restorations'];
        if ($s['check_void'] !== null) {
            $recoveries[] = $s['check_void'];
        }
        foreach ($recoveries as $a) {
            if ($on !== null && $a['on'] > $on) {
                continue;
            }
            foreach ($a['allocations'] as $row) {
                $amounts[$row['id']] = ($amounts[$row['id']] ?? 0) + $row['amount_minor'];
            }
        }
        foreach ([...$s['reissues'], ...$s['program_returns']] as $a) {
            foreach ($a['allocations'] as $row) {
                $amounts[$row['id']] = ($amounts[$row['id']] ?? 0) - $row['amount_minor'];
            }
        }
        return array_filter($amounts, static fn(int $minor): bool => $minor > 0);
    }

    public static function qualify(#[\SensitiveParameter] array $s, #[\SensitiveParameter] array $payment): void
    {
        $r = $payment['reissue'];
        self::reference($r);
        $p = $s['payment'];
        if (
            $r['payment_id'] !== $p['payment_id'] || $payment['payment_id'] === $p['payment_id'] ||
            $r['state_hash'] !== LedgerSchema::hash($s) || $r['retry_due_on'] !== $s['retry_due_on'] ||
            $r['unclaimed_due_on'] !== $s['unclaimed_due_on'] ||
            $r['timezone'] !== PellCashPaymentRules::issueTimezone($p) ||
            !in_array($s['status'], ['reconciliation_required', 'restored_pending_resolution'], true) ||
            $s['failed_on'] === null || $r['on'] < $s['failed_on'] ||
            $r['on'] > $s['retry_due_on'] ||
            $s['unclaimed_due_on'] !== null && $r['on'] > $s['unclaimed_due_on']
        ) {
            throw new InvalidArgumentException(
                trans('Reissue only actual restored funds within the retained deadlines.')
            );
        }
        foreach (['award_id', 'student_id', 'person_id', 'year', 'source_id', 'account_id'] as $key) {
            if ($payment[$key] !== $p[$key]) {
                throw new InvalidArgumentException();
            }
        }
        self::allocation($s, $payment['allocations'], $payment['amount_minor']);
        $original = array_column($p['cash_before']['lots'], null, 'id');
        $current = array_column($payment['cash_before']['lots'], null, 'id');
        foreach ($payment['allocations'] as $row) {
            $id = $row['id'];
            if (
                !isset($original[$id], $current[$id]) ||
                $current[$id]['created_on'] !== $original[$id]['created_on'] ||
                $current[$id]['due_on'] !== $original[$id]['due_on']
            ) {
                throw new InvalidArgumentException(trans('Preserve the original restored cash lot and deadline.'));
            }
        }
    }

    private static function allocation(
        #[\SensitiveParameter] array $s,
        #[\SensitiveParameter] array $rows,
        int $minor
    ): void {
        $available = self::available($s);
        $amounts = PellCashRestorationRules::allocations($rows, false);
        if ($minor < 1 || $minor > Money::MAX_MINOR || array_sum($amounts) !== $minor) {
            throw new InvalidArgumentException();
        }
        foreach ($amounts as $id => $amount) {
            if ($amount > ($available[$id] ?? 0)) {
                throw new InvalidArgumentException(trans('Allocate only restored funds not already reissued.'));
            }
        }
    }

    public static function action(#[\SensitiveParameter] array $a): void
    {
        LedgerSchema::keys($a, ['kind', 'payment_id', 'event_id', 'on', 'reference', 'amount_minor', 'allocations']);
        new EntityId($a['payment_id']);
        new EntityId($a['event_id']);
        EligibilityRules::date($a['on']);
        SapRules::text($a['reference'], 200);
        if (
            $a['kind'] !== 'link_reissue' || $a['payment_id'] !== PellCashPaymentRules::id($a['reference'])->value ||
            !is_int($a['amount_minor']) || $a['amount_minor'] < 1 || $a['amount_minor'] > Money::MAX_MINOR
        ) {
            throw new InvalidArgumentException();
        }
        PellCashRestorationRules::allocations($a['allocations'], false);
    }

    public static function apply(#[\SensitiveParameter] array $s, #[\SensitiveParameter] array $a): array
    {
        self::action($a);
        if (
            !in_array($s['status'], ['reconciliation_required', 'restored_pending_resolution'], true) ||
            $s['payment']['payment_id'] === $a['payment_id'] ||
            in_array($a['payment_id'], array_column($s['reissues'], 'payment_id'), true)
        ) {
            throw new InvalidArgumentException();
        }
        self::allocation($s, $a['allocations'], $a['amount_minor']);
        $s['reissues'][] = $a;
        $s['reissued_minor'] += $a['amount_minor'];
        $s['status'] = PellCashPaymentRules::dispositionStatus($s);
        $s['last_on'] = max($s['last_on'], $a['on']);
        return $s;
    }
}
