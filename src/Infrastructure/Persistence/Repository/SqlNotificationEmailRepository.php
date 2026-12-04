<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Communications\Repository\NotificationEmailRepository;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

/** Operational references only. Source writes and consent changes use the caller's transaction. */
final readonly class SqlNotificationEmailRepository implements NotificationEmailRepository
{
    private const string PREFERENCES = 'sis_notification_email_preferences';
    private const string JOBS = 'sis_notification_emails';

    public function __construct(private SqlRecords $sql)
    {
    }

    public function preferences(EntityId $person): ?array
    {
        return $this->sql->current(self::PREFERENCES, $person->value);
    }

    public function savePreferences(EntityId $person, int $version, array $values): void
    {
        $values['version'] = $version + 1;
        if ($version === 0) {
            $this->sql->insert(self::PREFERENCES, ['id' => $person->value] + $values);
        } elseif (
            $this->sql->update(self::PREFERENCES, $values, [
            'id' => $person->value, 'version' => $version,
            ]) !== 1
        ) {
            throw new ConcurrentModificationException();
        }
    }

    public function jobs(EntityId $person, EntityId $owner, ?EntityId $after = null): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            'SELECT * FROM ' . $q(self::JOBS) . ' WHERE ' . $q('person_id') . ' = ? AND '
            . $q('owner_user_id') . ' = ?' . ($after === null ? '' : ' AND ' . $q('id') . ' > ?')
            . ' ORDER BY ' . $q('id'),
            [$person->value, $owner->value, ...($after === null ? [] : [$after->value])],
            21,
        );
    }

    public function job(EntityId $id): ?array
    {
        return $this->sql->current(self::JOBS, $id->value);
    }

    public function enqueue(string $kind, array $notice): void
    {
        $person = new EntityId($notice['person_id']);
        $consent = $this->preferences($person);
        if (
            $consent === null || (int) $consent['enabled'] !== 1
            || $consent['owner_user_id'] !== $notice['owner_user_id']
        ) {
            return;
        }
        $this->forget($kind, new EntityId($notice['id']));
        $this->sql->insert(self::JOBS, [
            'id' => EntityId::generate()->value,
            'person_id' => $person->value,
            'owner_user_id' => $notice['owner_user_id'],
            'source_kind' => $kind,
            'notice_id' => $notice['id'],
            'notice_revision' => (int) $notice['revision'],
            'consent_version' => (int) $consent['version'],
            'version' => 1,
            'state' => 'queued',
            'attempt_id' => EntityId::generate()->value,
            'due_at' => 0,
            'lease_until' => 0,
        ]);
    }

    public function forget(string $kind, EntityId $notice, ?int $throughRevision = null): void
    {
        $q = $this->sql->quote(...);
        $this->sql->execute(
            'DELETE FROM ' . $q(self::JOBS) . ' WHERE ' . $q('source_kind') . ' = ? AND '
            . $q('notice_id') . ' = ?'
            . ($throughRevision === null ? '' : ' AND ' . $q('notice_revision') . ' <= ?'),
            [$kind, $notice->value, ...($throughRevision === null ? [] : [$throughRevision])],
        );
    }

    public function source(array $job): ?array
    {
        $owner = new EntityId($job['owner_user_id']);
        $person = new EntityId($job['person_id']);
        $notice = new EntityId($job['notice_id']);
        $row = match ($job['source_kind']) {
            'admissions' => (new SqlAdmissionUpdatesRepository($this->sql))->owned($owner, $notice),
            'enrollment' => (new SqlEnrollmentUpdatesRepository($this->sql))->owned($owner, $person, $notice),
            'waitlist' => (new SqlRegistrationUpdatesRepository($this->sql))->owned($owner, $person, $notice),
            'advising' => (new SqlAdvisingUpdatesRepository($this->sql))->owned($owner, $person, $notice),
            'grades' => (new SqlAcademicUpdatesRepository($this->sql))->owned($owner, $person, $notice),
            'standing' => (new SqlStandingUpdatesRepository($this->sql))->owned($owner, $person, $notice),
            'graduation' => (new SqlGraduationUpdatesRepository($this->sql))->owned($owner, $person, $notice),
            'transcript' => (new SqlTranscriptUpdatesRepository($this->sql))->owned($owner, $person, $notice),
            default => null,
        };
        if (
            $row === null || $row['person_id'] !== $person->value
            || (int) $row['revision'] !== (int) $job['notice_revision']
            || ($job['source_kind'] === 'admissions'
                ? (int) $row['read_revision'] >= (int) $row['revision']
                : $row['read_at'] !== null)
        ) {
            return null;
        }
        // No source contents escape the repository.
        return ['id' => $row['id'], 'revision' => (int) $row['revision']];
    }

    public function claim(int $now): ?array
    {
        $q = $this->sql->quote(...);
        $candidate = $this->sql->fetch(
            'SELECT ' . $q('id') . ' FROM ' . $q(self::JOBS) . ' WHERE ('
            . $q('state') . ' = ? AND ' . $q('due_at') . ' <= ?) OR ('
            . $q('state') . ' IN (?, ?) AND ' . $q('lease_until') . ' <= ?)'
            . ' ORDER BY ' . $q('due_at') . ', ' . $q('id'),
            ['queued', $now, 'checking', 'sending', $now],
            1,
        )[0] ?? null;
        if ($candidate === null) {
            return null;
        }
        $row = $this->job(new EntityId($candidate['id']));
        if (
            $row === null || !in_array($row['state'], ['queued', 'checking', 'sending'], true)
            || ($row['state'] === 'queued' ? (int) $row['due_at'] > $now : (int) $row['lease_until'] > $now)
        ) {
            return null;
        }
        $values = [
            'state' => $row['state'] === 'sending' ? 'uncertain' : 'checking',
            'version' => (int) $row['version'] + 1,
            'lease_until' => $now + 120,
        ];
        $this->sql->update(self::JOBS, $values, ['id' => $row['id'], 'version' => $row['version']]);
        return array_replace($row, $values);
    }

    public function beginSend(EntityId $id, int $version, int $now): bool
    {
        return $this->sql->update(self::JOBS, [
            'state' => 'sending', 'version' => $version + 1, 'lease_until' => $now + 120,
        ], ['id' => $id->value, 'version' => $version, 'state' => 'checking']) === 1;
    }

    public function finish(EntityId $id, int $version, string $state, int $now): void
    {
        if ($state === 'sent') {
            $this->remove($id, $version);
        } elseif ($state === 'uncertain') {
            $this->sql->update(self::JOBS, [
                'state' => 'uncertain', 'version' => $version + 1, 'lease_until' => 0, 'due_at' => $now,
            ], ['id' => $id->value, 'version' => $version, 'state' => 'sending']);
        } else {
            throw new \InvalidArgumentException('Invalid notification delivery outcome.');
        }
    }

    public function retry(EntityId $id, int $version, int $now): void
    {
        if (
            $this->sql->update(self::JOBS, [
            'state' => 'queued', 'version' => $version + 1, 'due_at' => $now, 'lease_until' => 0,
            'attempt_id' => EntityId::generate()->value,
            ], ['id' => $id->value, 'version' => $version, 'state' => 'uncertain']) !== 1
        ) {
            throw new ConcurrentModificationException();
        }
    }

    public function remove(EntityId $id, ?int $version = null): void
    {
        $q = $this->sql->quote(...);
        $this->sql->execute(
            'DELETE FROM ' . $q(self::JOBS) . ' WHERE ' . $q('id') . ' = ?'
            . ($version === null ? '' : ' AND ' . $q('version') . ' = ?'),
            [$id->value, ...($version === null ? [] : [$version])]
        );
    }

    public function clear(EntityId $person): void
    {
        $q = $this->sql->quote(...);
        $this->sql->execute('DELETE FROM ' . $q(self::JOBS) . ' WHERE ' . $q('person_id') . ' = ?', [$person->value]);
    }
}
