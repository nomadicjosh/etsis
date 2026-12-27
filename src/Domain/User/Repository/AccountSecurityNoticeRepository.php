<?php

declare(strict_types=1);

namespace Domain\User\Repository;

use Domain\Shared\ValueObject\EntityId;

/**
 * Disposable delivery work for account security notices. Rows hold a sealed recipient binding, never a rendered
 * message, and are removed once sent. They are support data, not account history.
 */
interface AccountSecurityNoticeRepository
{
    /** Stage one notice for a change unless that change already has one. Uses the caller's transaction. */
    public function enqueue(
        EntityId $user,
        string $kind,
        string $change,
        #[\SensitiveParameter] string $sealed,
        int $now,
    ): bool;

    /** The account's current sign-in email from the account projection, or null when it has none. */
    public function accountEmail(EntityId $user): ?string;

    /** Whether the account still has an unfinished first-password setup (setting it is not a change). */
    public function setupPending(EntityId $user): bool;

    /** @return array<string,mixed>|null */
    public function claim(int $now): ?array;

    public function beginSend(EntityId $id, int $version, int $now): bool;

    public function finish(EntityId $id, int $version, string $state, int $now): void;

    public function discard(EntityId $id, int $version): void;

    /** Remove at most $limit notices staged before $before, whatever their state. */
    public function expire(int $before, int $limit): int;
}
