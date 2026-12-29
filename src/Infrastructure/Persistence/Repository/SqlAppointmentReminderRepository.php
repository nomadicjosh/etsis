<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Advising\AdvisingAppointment;
use Domain\Advising\Repository\AppointmentReminderRepository;
use Domain\Communications\Service\MessageCipher;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use PDOException;
use Throwable;

final readonly class SqlAppointmentReminderRepository implements AppointmentReminderRepository
{
    public const string TABLE = 'sis_advising_appointment_reminders';
    private const string APPOINTMENTS = 'sis_advising_appointments';
    private const int LEASE_SECONDS = 120;

    private SqlAdvisingAppointmentRepository $appointments;

    public function __construct(private SqlRecords $sql, MessageCipher $cipher, UnitOfWork $transactions)
    {
        $this->appointments = new SqlAdvisingAppointmentRepository($sql, $cipher, $transactions);
    }

    public function stage(string $from, string $through, int $limit, int $now): int
    {
        $q = $this->sql->quote(...);
        $rows = $this->sql->fetch(
            'SELECT a.' . $q('id') . ' AS ' . $q('id') . ', a.' . $q('student_id') . ' AS ' . $q('student_id')
            . ', a.' . $q('version') . ' AS ' . $q('version') . ', a.' . $q('starts_at') . ' AS ' . $q('starts_at')
            . ' FROM ' . $q(self::APPOINTMENTS) . ' a WHERE a.' . $q('status') . ' = ? AND a.' . $q('starts_at')
            . ' > ? AND a.' . $q('starts_at') . ' <= ? AND NOT EXISTS (SELECT 1 FROM ' . $q(self::TABLE) . ' r WHERE r.'
            . $q('appointment_id') . ' = a.' . $q('id') . ' AND r.' . $q('appointment_version') . ' = a.'
            . $q('version') . ') ORDER BY a.' . $q('starts_at') . ', a.' . $q('id'),
            ['scheduled', $from, $through],
            $limit,
        );
        $queued = 0;
        foreach ($rows as $row) {
            try {
                $this->sql->insert(self::TABLE, [
                    'id' => EntityId::generate()->value,
                    'appointment_id' => (string) $row['id'],
                    'student_id' => (string) $row['student_id'],
                    'appointment_version' => (int) $row['version'],
                    'starts_at' => (string) $row['starts_at'],
                    'state' => 'queued',
                    'version' => 0,
                    'attempt_id' => EntityId::generate()->value,
                    'lease_until' => 0,
                    'created_at' => $now,
                    'finished_at' => null,
                ]);
                $queued++;
            } catch (PDOException $error) {
                // Another run queued this revision first.
                if (!in_array((string) $error->getCode(), ['23000', '23505'], true)) {
                    throw $error;
                }
            }
        }
        return $queued;
    }

    public function claim(int $now): ?array
    {
        $q = $this->sql->quote(...);
        $candidate = $this->sql->fetch(
            'SELECT ' . $q('id') . ' FROM ' . $q(self::TABLE) . ' WHERE ' . $q('state') . ' = ? OR ('
            . $q('state') . ' IN (?, ?) AND ' . $q('lease_until') . ' <= ?) ORDER BY ' . $q('starts_at') . ', '
            . $q('id'),
            ['queued', 'checking', 'sending', $now],
            1,
        )[0] ?? null;
        if ($candidate === null) {
            return null;
        }
        $row = $this->sql->current(self::TABLE, (string) $candidate['id']);
        if (
            $row === null || !in_array($row['state'], ['queued', 'checking', 'sending'], true)
            || ($row['state'] !== 'queued' && (int) $row['lease_until'] > $now)
        ) {
            return null;
        }
        // A lease that ran out while sending may have reached the provider: never hand it off again.
        $version = (int) $row['version'] + 1;
        $values = $row['state'] === 'sending'
        ? ['state' => 'uncertain', 'version' => $version, 'lease_until' => 0, 'finished_at' => $now]
        : ['state' => 'checking', 'version' => $version, 'lease_until' => $now + self::LEASE_SECONDS];
        if ($this->sql->update(self::TABLE, $values, ['id' => $row['id'], 'version' => $row['version']]) !== 1) {
            return null;
        }
        return array_replace($row, $values);
    }

    public function appointment(EntityId $id): ?AdvisingAppointment
    {
        $row = $this->sql->rows(self::APPOINTMENTS, ['id' => $id->value], 1)[0] ?? null;
        if ($row === null) {
            return null;
        }
        try {
            $item = $this->appointments->retained($row);
            foreach (SqlAdvisingAppointmentRepository::columns($item) as $key => $value) {
                if ((string) $row[$key] !== (string) $value) {
                    return null;
                }
            }
            return $item;
        } catch (Throwable) {
            return null;
        }
    }

    public function recipient(EntityId $owner, EntityId $student): ?string
    {
        $q = $this->sql->quote(...);
        $row = $this->sql->fetch(
            'SELECT u.' . $q('email') . ' AS ' . $q('email') . ' FROM ' . $q('sis_students') . ' s JOIN '
            . $q('sis_persons') . ' p ON p.' . $q('id') . ' = s.' . $q('person_id') . ' JOIN ' . $q('users')
            . ' u ON u.' . $q('user_id') . ' = p.' . $q('owner_user_id') . ' WHERE s.' . $q('id') . ' = ? AND p.'
            . $q('owner_user_id') . ' = ?',
            [$student->value, $owner->value],
            1,
        )[0] ?? null;
        $email = $row['email'] ?? null;
        return is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null;
    }

    public function hostName(EntityId $person): ?string
    {
        $row = $this->sql->rows('sis_persons', ['id' => $person->value], 1)[0] ?? null;
        if ($row === null) {
            return null;
        }
        $name = trim(trim((string) ($row['given_name'] ?? '')) . ' ' . trim((string) ($row['family_name'] ?? '')));
        return $name === '' ? null : $name;
    }

    public function beginSend(EntityId $id, int $version, int $now): bool
    {
        return $this->sql->update(self::TABLE, [
            'state' => 'sending', 'version' => $version + 1, 'lease_until' => $now + self::LEASE_SECONDS,
        ], ['id' => $id->value, 'version' => $version, 'state' => 'checking']) === 1;
    }

    public function finish(EntityId $id, int $version, string $state, int $now): void
    {
        $from = match ($state) {
            'skipped' => 'checking',
            'sent', 'uncertain' => 'sending',
            default => throw new \InvalidArgumentException('Invalid appointment reminder outcome.'),
        };
        $this->sql->update(self::TABLE, [
            'state' => $state, 'version' => $version + 1, 'lease_until' => 0, 'finished_at' => $now,
        ], ['id' => $id->value, 'version' => $version, 'state' => $from]);
    }

    public function prune(int $before, int $limit): int
    {
        $q = $this->sql->quote(...);
        $removed = 0;
        $rows = $this->sql->fetch(
            'SELECT ' . $q('id') . ' FROM ' . $q(self::TABLE) . ' WHERE ' . $q('created_at') . ' < ? ORDER BY '
            . $q('created_at') . ', ' . $q('id'),
            [$before],
            $limit,
        );
        foreach ($rows as $row) {
            $removed += $this->sql->execute(
                'DELETE FROM ' . $q(self::TABLE) . ' WHERE ' . $q('id') . ' = ? AND ' . $q('created_at') . ' < ?',
                [$row['id'], $before],
            );
        }
        return $removed;
    }
}
