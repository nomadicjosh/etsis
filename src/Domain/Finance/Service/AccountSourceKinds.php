<?php

declare(strict_types=1);

namespace Domain\Finance\Service;

use Domain\Finance\ValueObject\AccountSource;
use LogicException;

/**
 * Process registry of installed account source kinds. Accounts are rebuilt by replay without dependency
 * injection, so the composition root registers pure kinds here during boot. An unregistered source is treated
 * with the most restrictive generic rules.
 */
final class AccountSourceKinds
{
    /** @var array<string, AccountSourceKind> */
    private static array $kinds = [];

    public static function register(AccountSourceKind ...$kinds): void
    {
        foreach ($kinds as $kind) {
            $key = $kind->key();
            if (!in_array($key, AccountSource::KEYS, true)) {
                throw new LogicException('An account source kind must use a recorded source key.');
            }
            $current = self::$kinds[$key] ?? null;
            if ($current !== null && $current::class !== $kind::class) {
                throw new LogicException('Another kind is already registered for this account source.');
            }
            self::$kinds[$key] = $kind;
        }
    }

    public static function for(string $key): ?AccountSourceKind
    {
        return self::$kinds[$key] ?? null;
    }

    /**
     * Replace the installed kinds and return the previous set, for isolated composition and tests.
     *
     * @param list<AccountSourceKind> $kinds
     * @return list<AccountSourceKind>
     */
    public static function replace(array $kinds): array
    {
        $previous = array_values(self::$kinds);
        self::$kinds = [];
        self::register(...$kinds);
        return $previous;
    }
}
