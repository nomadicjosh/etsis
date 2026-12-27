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
        $values = [
            'state' => $row['state'] === 'sending' ? 'uncertain' : 'checking',
            'version' => (int) $row['version'] + 1,
            'lease_until' => $row['state'] === 'sending' ? 0 : $now + 120,
        ];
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
}
