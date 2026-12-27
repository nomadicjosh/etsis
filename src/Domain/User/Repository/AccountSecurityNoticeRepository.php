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

    /** Remove at most $limit operator review receipts recorded before $before. */
    public function expireReviews(int $before, int $limit): int;

    /**
     * Notices whose delivery is uncertain, oldest staged first, after the given position.
     *
     * @param array{created_at:int,id:string}|null $after
     * @return list<array<string,mixed>>
     */
    public function uncertain(?array $after, int $limit): array;

    /**
     * One notice; with $lock, the current row locked within the caller's transaction.
     *
     * @return array<string,mixed>|null
     */
    public function notice(EntityId $id, bool $lock = false): ?array;

    /**
     * Display names of account owners, keyed by user ID.
     *
     * @param list<string> $users
     * @return array<string,array{given:?string,family:?string}>
     */
    public function owners(array $users): array;

    /** Queue an uncertain notice again with a new handoff attempt. False when it changed since review. */
    public function resend(EntityId $id, int $version, int $now): bool;

    /** Remove an uncertain notice the operator dismissed. False when it changed since review. */
    public function dismiss(EntityId $id, int $version): bool;

    /** @return array<string,mixed>|null */
    public function review(EntityId $operation): ?array;

    /** @param array<string,mixed> $review */
    public function recordReview(array $review): void;
}
