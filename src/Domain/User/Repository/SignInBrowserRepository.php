<?php

declare(strict_types=1);

namespace Domain\User\Repository;

use Domain\Shared\ValueObject\EntityId;

/** Remembered sign-in browsers: keyed hashes and times only. Support data, not account history. */
interface SignInBrowserRepository
{
    /** Locks the account for the rest of the transaction, so two sign-ins on one account are decided in turn. */
    public function lockAccount(EntityId $user): void;

    /** True once the account's browsers are remembered. */
    public function remembering(EntityId $user): bool;

    public function startRemembering(EntityId $user, int $now): void;

    /** @return array{id:string,last_seen_at:int}|null */
    public function browser(EntityId $user, string $hash): ?array;

    public function remember(EntityId $id, EntityId $user, string $hash, int $now): void;

    public function seen(EntityId $id, int $now): void;

    /** Forgets this account's browsers last used before $before; returns how many. */
    public function forgetUnused(EntityId $user, int $before): int;

    /** Forgets this account's oldest browsers beyond $keep; returns how many. */
    public function keepNewest(EntityId $user, int $keep): int;

    /** Forgets at most $limit browsers of any account last used before $before; returns how many. */
    public function expire(int $before, int $limit): int;
}
