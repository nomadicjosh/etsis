<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Shared\ValueObject\EntityId;
use Domain\User\Repository\SignInBrowserRepository;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlSignInBrowserRepository implements SignInBrowserRepository
{
    private const string TABLE = 'sis_sign_in_browsers';
    private const string ACCOUNTS = 'sis_sign_in_browser_accounts';

    public function __construct(private SqlRecords $sql)
    {
    }

    public function lockAccount(EntityId $user): void
    {
        $this->sql->lock('users', $user->value, 'user_id', 'user_id');
    }

    public function remembering(EntityId $user): bool
    {
        return $this->sql->rows(self::ACCOUNTS, ['user_id' => $user->value], 1) !== [];
    }

    public function startRemembering(EntityId $user, int $now): void
    {
        $this->sql->insert(self::ACCOUNTS, ['user_id' => $user->value, 'remembered_since' => $now]);
    }

    public function browser(EntityId $user, string $hash): ?array
    {
        $row = $this->sql->rows(self::TABLE, ['user_id' => $user->value, 'browser_hash' => $hash], 1)[0] ?? null;
        return $row === null ? null : ['id' => (string) $row['id'], 'last_seen_at' => (int) $row['last_seen_at']];
    }

    public function remember(EntityId $id, EntityId $user, string $hash, int $now): void
    {
        $this->sql->insert(self::TABLE, ['id' => $id->value, 'user_id' => $user->value, 'browser_hash' => $hash,
            'first_seen_at' => $now, 'last_seen_at' => $now]);
    }

    public function seen(EntityId $id, int $now): void
    {
        $this->sql->update(self::TABLE, ['last_seen_at' => $now], ['id' => $id->value]);
    }

    public function forgetUnused(EntityId $user, int $before): int
    {
        $q = $this->sql->quote(...);
        return $this->sql->execute(
            'DELETE FROM ' . $q(self::TABLE) . ' WHERE ' . $q('user_id') . ' = ? AND ' . $q('last_seen_at') . ' < ?',
            [$user->value, $before],
        );
    }

    public function keepNewest(EntityId $user, int $keep): int
    {
        $q = $this->sql->quote(...);
        $rows = $this->sql->fetch(
            'SELECT ' . $q('id') . ' FROM ' . $q(self::TABLE) . ' WHERE ' . $q('user_id') . ' = ? ORDER BY '
            . $q('last_seen_at') . ' DESC, ' . $q('id') . ' DESC',
            [$user->value],
            $keep + 50,
        );
        $removed = 0;
        foreach (array_slice($rows, $keep) as $row) {
            $removed += $this->sql->execute(
                'DELETE FROM ' . $q(self::TABLE) . ' WHERE ' . $q('id') . ' = ?',
                [(string) $row['id']],
            );
        }
        return $removed;
    }

    public function expire(int $before, int $limit): int
    {
        $q = $this->sql->quote(...);
        $rows = $this->sql->fetch(
            'SELECT ' . $q('id') . ' FROM ' . $q(self::TABLE) . ' WHERE ' . $q('last_seen_at') . ' < ? ORDER BY '
            . $q('last_seen_at') . ', ' . $q('id'),
            [$before],
            $limit,
        );
        $removed = 0;
        foreach ($rows as $row) {
            $removed += $this->sql->execute(
                'DELETE FROM ' . $q(self::TABLE) . ' WHERE ' . $q('id') . ' = ? AND ' . $q('last_seen_at') . ' < ?',
                [(string) $row['id'], $before],
            );
        }
        return $removed;
    }
}
