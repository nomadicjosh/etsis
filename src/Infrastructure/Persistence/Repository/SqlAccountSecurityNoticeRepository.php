<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Shared\ValueObject\EntityId;
use Domain\User\Repository\AccountSecurityNoticeRepository;
use Infrastructure\Persistence\SqlRecords;

/** Operational rows only. Staging uses the caller's transaction, so a notice exists only for a saved change. */
final readonly class SqlAccountSecurityNoticeRepository implements AccountSecurityNoticeRepository
{
    private const string NOTICES = 'sis_account_security_notices';
    private const string REVIEWS = 'sis_account_security_notice_reviews';

    public function __construct(private SqlRecords $sql)
    {
    }

    public function enqueue(
        EntityId $user,
        string $kind,
        string $change,
        #[\SensitiveParameter] string $sealed,
        int $now,
    ): bool {
        $key = ['user_id' => $user->value, 'kind' => $kind, 'change_ref' => $change];
        if ($this->sql->rows(self::NOTICES, $key, 1) !== []) {
            return false;
        }
        $this->sql->insert(self::NOTICES, ['id' => EntityId::generate()->value] + $key + [
            'version' => 1,
            'state' => 'queued',
            'attempt_id' => EntityId::generate()->value,
            'due_at' => $now,
            'lease_until' => 0,
            'created_at' => $now,
            'sealed_notice' => $sealed,
        ]);
        return true;
    }

    public function accountEmail(EntityId $user): ?string
    {
        $email = $this->sql->rows('users', ['user_id' => $user->value], 1)[0]['email'] ?? null;
        return is_string($email) && $email !== '' ? $email : null;
    }

    public function setupPending(EntityId $user): bool
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            'SELECT ' . $q('id') . ' FROM ' . $q('sis_account_setup') . ' WHERE ' . $q('user_id') . ' = ? AND '
            . $q('consumed_at') . ' IS NULL',
            [$user->value],
            1,
        ) !== [];
    }

    public function claim(int $now): ?array
    {
        $q = $this->sql->quote(...);
        $candidate = $this->sql->fetch(
            'SELECT ' . $q('id') . ' FROM ' . $q(self::NOTICES) . ' WHERE ('
            . $q('state') . ' = ? AND ' . $q('due_at') . ' <= ?) OR ('
            . $q('state') . ' IN (?, ?) AND ' . $q('lease_until') . ' <= ?)'
            . ' ORDER BY ' . $q('due_at') . ', ' . $q('id'),
            ['queued', $now, 'checking', 'sending', $now],
            1,
        )[0] ?? null;
        if ($candidate === null) {
            return null;
        }
        $row = $this->sql->current(self::NOTICES, $candidate['id']);
        if (
            $row === null || !in_array($row['state'], ['queued', 'checking', 'sending'], true)
            || ($row['state'] === 'queued' ? (int) $row['due_at'] > $now : (int) $row['lease_until'] > $now)
        ) {
            return null;
        }
        // A lease that ran out while sending may have reached the provider: never hand it off again.
        $values = $row['state'] === 'sending' ? [
            'state' => 'uncertain',
            'version' => (int) $row['version'] + 1,
            'lease_until' => 0,
            'uncertain_at' => $now,
            'uncertain_reason' => 'interrupted',
        ] : ['state' => 'checking', 'version' => (int) $row['version'] + 1, 'lease_until' => $now + 120];
        if (
            $this->sql->update(self::NOTICES, $values, ['id' => $row['id'], 'version' => $row['version']]) !== 1
        ) {
            return null;
        }
        return array_replace($row, $values);
    }

    public function beginSend(EntityId $id, int $version, int $now): bool
    {
        return $this->sql->update(self::NOTICES, [
            'state' => 'sending', 'version' => $version + 1, 'lease_until' => $now + 120,
        ], ['id' => $id->value, 'version' => $version, 'state' => 'checking']) === 1;
    }

    public function finish(EntityId $id, int $version, string $state, int $now): void
    {
        if ($state === 'sent') {
            $this->discard($id, $version);
        } elseif ($state === 'uncertain') {
            $this->sql->update(self::NOTICES, [
                'state' => 'uncertain', 'version' => $version + 1, 'lease_until' => 0, 'due_at' => $now,
                'uncertain_at' => $now, 'uncertain_reason' => 'handoff_failed',
            ], ['id' => $id->value, 'version' => $version, 'state' => 'sending']);
        } else {
            throw new \InvalidArgumentException('Invalid security notice outcome.');
        }
    }

    public function discard(EntityId $id, int $version): void
    {
        $this->sql->execute(
            'DELETE FROM ' . $this->sql->quote(self::NOTICES) . ' WHERE ' . $this->sql->quote('id') . ' = ? AND '
            . $this->sql->quote('version') . ' = ?',
            [$id->value, $version],
        );
    }

    public function expire(int $before, int $limit): int
    {
        $q = $this->sql->quote(...);
        $removed = 0;
        $rows = $this->sql->fetch(
            'SELECT ' . $q('id') . ' FROM ' . $q(self::NOTICES) . ' WHERE ' . $q('created_at') . ' < ? ORDER BY '
            . $q('created_at') . ', ' . $q('id'),
            [$before],
            $limit,
        );
        foreach ($rows as $row) {
            $removed += $this->sql->execute(
                'DELETE FROM ' . $q(self::NOTICES) . ' WHERE ' . $q('id') . ' = ? AND ' . $q('created_at') . ' < ?',
                [$row['id'], $before],
            );
        }
        return $removed;
    }

    public function expireReviews(int $before, int $limit): int
    {
        $q = $this->sql->quote(...);
        $removed = 0;
        $rows = $this->sql->fetch(
            'SELECT ' . $q('id') . ' FROM ' . $q(self::REVIEWS) . ' WHERE ' . $q('created_at') . ' < ? ORDER BY '
            . $q('created_at') . ', ' . $q('id'),
            [$before],
            $limit,
        );
        foreach ($rows as $row) {
            $removed += $this->sql->execute(
                'DELETE FROM ' . $q(self::REVIEWS) . ' WHERE ' . $q('id') . ' = ? AND ' . $q('created_at') . ' < ?',
                [$row['id'], $before],
            );
        }
        return $removed;
    }

    public function uncertain(?array $after, int $limit): array
    {
        $q = $this->sql->quote(...);
        $sql = 'SELECT * FROM ' . $q(self::NOTICES) . ' WHERE ' . $q('state') . ' = ?';
        $args = ['uncertain'];
        if ($after !== null) {
            $sql .= ' AND (' . $q('created_at') . ' > ? OR (' . $q('created_at') . ' = ? AND ' . $q('id') . ' > ?))';
            array_push($args, $after['created_at'], $after['created_at'], $after['id']);
        }
        return $this->sql->fetch($sql . ' ORDER BY ' . $q('created_at') . ', ' . $q('id'), $args, $limit);
    }

    public function notice(EntityId $id, bool $lock = false): ?array
    {
        // Inside the caller's transaction the current read also locks the row.
        return $lock ? $this->sql->current(self::NOTICES, $id->value)
        : $this->sql->rows(self::NOTICES, ['id' => $id->value], 1)[0] ?? null;
    }

    public function owners(array $users): array
    {
        if ($users === []) {
            return [];
        }
        $q = $this->sql->quote(...);
        $rows = $this->sql->fetch(
            'SELECT u.' . $q('user_id') . ' AS ' . $q('user_id') . ', p.' . $q('given_name') . ' AS '
            . $q('given') . ', p.' . $q('family_name') . ' AS ' . $q('family') . ', u.' . $q('first_name')
            . ' AS ' . $q('first') . ', u.' . $q('last_name') . ' AS ' . $q('last') . ' FROM ' . $q('users')
            . ' u LEFT JOIN ' . $q('sis_persons') . ' p ON p.' . $q('owner_user_id') . ' = u.' . $q('user_id')
            . ' WHERE u.' . $q('user_id') . ' IN (' . implode(', ', array_fill(0, count($users), '?')) . ')',
            array_values($users),
            count($users) + 1,
        );
        $names = [];
        foreach ($rows as $row) {
            $given = $row['given'] ?? null;
            $family = $row['family'] ?? null;
            $names[(string) $row['user_id']] = [
                'given' => is_string($given) && $given !== '' ? $given : ($row['first'] ?? null),
                'family' => is_string($family) && $family !== '' ? $family : ($row['last'] ?? null),
            ];
        }
        return $names;
    }

    public function resend(EntityId $id, int $version, int $now): bool
    {
        $row = $this->sql->current(self::NOTICES, $id->value);
        if ($row === null || $row['state'] !== 'uncertain' || (int) $row['version'] !== $version) {
            return false;
        }
        return $this->sql->update(self::NOTICES, [
            'state' => 'queued',
            'version' => $version + 1,
            'attempt_id' => EntityId::generate()->value,
            'due_at' => $now,
            'lease_until' => 0,
            'uncertain_at' => 0,
            'uncertain_reason' => null,
            'resends' => (int) $row['resends'] + 1,
        ], ['id' => $id->value, 'version' => $version, 'state' => 'uncertain']) === 1;
    }

    public function dismiss(EntityId $id, int $version): bool
    {
        $q = $this->sql->quote(...);
        return $this->sql->execute(
            'DELETE FROM ' . $q(self::NOTICES) . ' WHERE ' . $q('id') . ' = ? AND ' . $q('version') . ' = ? AND '
            . $q('state') . ' = ?',
            [$id->value, $version, 'uncertain'],
        ) === 1;
    }

    public function review(EntityId $operation): ?array
    {
        return $this->sql->rows(self::REVIEWS, ['id' => $operation->value], 1)[0] ?? null;
    }

    public function recordReview(array $review): void
    {
        $this->sql->insert(self::REVIEWS, $review);
    }
}
