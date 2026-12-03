<?php

declare(strict_types=1);

namespace Domain\Payments\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Signed account capacity in an existing journal; never a new financial posting. */
final class JournalAllocations
{
    public static function lines(array $lines): void
    {
        if (!array_is_list($lines) || count($lines) < 2 || count($lines) > 3) {
            throw new \InvalidArgumentException();
        }
        $seen = [];
        $sum = 0;
        foreach ($lines as $line) {
            LedgerSchema::keys($line, ['account_id', 'minor']);
            new EntityId($line['account_id']);
            if (
                isset($seen[$line['account_id']]) || !is_int($line['minor']) || $line['minor'] === 0
                || abs($line['minor']) > Money::MAX_MINOR
            ) {
                throw new \InvalidArgumentException();
            }
            $seen[$line['account_id']] = true;
            $sum += $line['minor'];
        }
        if ($sum !== 0) {
            throw new \InvalidArgumentException();
        }
    }

    public static function expected(array $d): array
    {
        $lines = array_map(static fn ($line): array => [
            'account_id' => $line->accountId->value, 'minor' => $line->amount->minor,
        ], SettlementSchema::lines(array_replace($d, ['action' => 'reconcile'])));
        usort($lines, static fn (array $a, array $b): int => strcmp($a['account_id'], $b['account_id']));
        return $lines;
    }

    public static function totals(array $lines): array
    {
        $totals = [];
        foreach ($lines as $line) {
            $minor = $line['minor'];
            if ($minor === 0) {
                continue;
            }
            $key = self::key($line['account_id'], $minor);
            $totals[$key] = ($totals[$key] ?? 0) + $minor;
            if (abs($totals[$key]) > Money::MAX_MINOR) {
                throw new \InvalidArgumentException();
            }
        }
        ksort($totals);
        return array_filter($totals, static fn (int $minor): bool => $minor !== 0);
    }

    public static function subtract(array $remaining, array $lines): array
    {
        self::lines($lines);
        foreach ($lines as $line) {
            $amount = $line['minor'];
            $key = self::key($line['account_id'], $amount);
            $room = $remaining[$key] ?? 0;
            if ($room === 0 || ($room < 0) !== ($amount < 0) || abs($amount) > abs($room)) {
                throw new \InvalidArgumentException(trans(
                    'This allocation exceeds the remaining signed amounts in the manual journal.',
                ));
            }
            $remaining[$key] -= $amount;
        }
        return $remaining;
    }

    /** Replay a verified release into the same recorded side, without creating more capacity. */
    public static function release(array $remaining, array $lines, array $full): array
    {
        self::lines($lines);
        foreach ($lines as $line) {
            $amount = $line['minor'];
            $key = self::key($line['account_id'], $amount);
            if (!array_key_exists($key, $remaining) || !array_key_exists($key, $full)) {
                throw new \InvalidArgumentException();
            }
            $restored = $remaining[$key] + $amount;
            if (abs($restored) > abs($full[$key]) || ($restored < 0) !== ($full[$key] < 0)) {
                throw new \InvalidArgumentException();
            }
            $remaining[$key] = $restored;
        }
        return $remaining;
    }

    /** A side is internal capacity identity. Retained allocation lines keep their original shape. */
    private static function key(string $account, int $minor): string
    {
        return $account . ':' . ($minor < 0 ? 'credit' : 'debit');
    }

    /** Preserve the established summary for earlier single-sided journals and captured certifications. */
    public static function summary(array $remaining): array
    {
        return array_map(
            static fn (string $key, int $minor): array => ['account_id' => substr($key, 0, 26), 'minor' => $minor],
            array_keys($remaining),
            array_values($remaining),
        );
    }
}
