<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Access\Repository\AccessRepository;
use Domain\Advising\AppointmentTime;
use Domain\Communications\Service\MessageCipher;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\AdvisingCheckInStorage;
use Infrastructure\Persistence\Repository\SqlAdvisingAppointmentRepository;
use Infrastructure\Persistence\SqlAdvisingRecoveryCopies;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlAdvisingOperationalRecovery
{
    private SqlAdvisingRecoveryCopies $copies;

    public function __construct(
        private SqlRecords $sql,
        private MessageCipher $cipher,
        private SqlAdvisingAppointmentRepository $appointments,
        private AccessRepository $roles,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->copies = new SqlAdvisingRecoveryCopies($sql, $transactions);
    }

    public function run(EntityId $id, bool $appointment, bool $apply): string
    {
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $table = $appointment ? 'sis_advising_appointments' : 'sis_advising_checkins';
        $key = ['id' => $id->value];
        return $this->transactions->run(function () use ($id, $appointment, $apply, $window, $table, $key): string {
            if ($apply) {
                $this->roles->lock();
            }
            $before = $apply ? $this->sql->current($table, $id->value) : $this->row($table, $key);
            $copy = $this->copies->read($appointment, $id->value);
            $source = $copy ?? $before;
            if ($source === null) {
                return 'not_found';
            }
            if (
                $copy !== null && $before !== null &&
                $before['sealed_data'] !== $copy['sealed_data']
            ) {
                $this->assertUnreadable($appointment, $before);
            }
            $item = $appointment ? $this->appointments->retained($source)
                : AdvisingCheckInStorage::retained($source, $this->cipher);
            $columns = ($appointment ? SqlAdvisingAppointmentRepository::columns($item)
                : AdvisingCheckInStorage::columns($item)) + ['sealed_data' => $source['sealed_data']];
            if ($columns['id'] !== $id->value || ($before !== null && array_diff_key($columns, $before) !== [])) {
                throw new CorruptHistoryException();
            }
            $identity = $this->identity($columns);
            $changed = $before === null;
            foreach ($columns as $column => $value) {
                $actual = $before[$column] ?? null;
                if (is_int($value) ? (string) $value !== (string) $actual : $value !== $actual) {
                    $changed = true;
                }
            }

            if ($appointment && $changed && $columns['status'] === 'scheduled') {
                $time = $item->facts()['time'];
                $conflict = $this->appointments->conflict(
                    new EntityId($columns['student_id']),
                    new EntityId($columns['host_person_id']),
                    $id,
                    new AppointmentTime($time['start'], $time['end'], $time['timezone']),
                );
                if ($conflict) {
                    return 'schedule_conflict';
                }
            }
            if ($apply && $changed) {
                if ($before === null) {
                    $this->sql->insert($table, $columns);
                } elseif ($this->sql->update($table, $columns, $key + ['version' => $before['version']]) !== 1) {
                    throw new ConcurrentModificationException();
                }
            }
            $after = $this->row($table, $key);
            $expected = $apply ? array_replace($before ?? [], $columns) : $before;
            if (
                !$this->matches($after, $expected) ||
                $this->copies->read($appointment, $id->value) !== $copy ||
                $this->identity($columns) !== $identity ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function assertUnreadable(bool $appointment, #[\SensitiveParameter] array $row): void
    {
        try {
            if ($appointment) {
                $this->appointments->retained($row);
            } else {
                AdvisingCheckInStorage::retained($row, $this->cipher);
            }
        } catch (CorruptHistoryException) {
            return;
        }
        throw new CorruptHistoryException();
    }

    private function matches(?array $after, ?array $expected): bool
    {
        if ($after === null || $expected === null) {
            return $after === $expected;
        }
        ksort($after);
        ksort($expected);
        return array_diff_key($after, ['version' => true]) === array_diff_key($expected, ['version' => true])
        && (string) $after['version'] === (string) $expected['version'];
    }

    private function row(string $table, array $key): ?array
    {
        return $this->sql->rows($table, $key, 1)[0] ?? null;
    }

    private function identity(array $columns): array
    {
        $student = $this->row('sis_students', ['id' => $columns['student_id']]);
        $pursuit = $this->row('sis_student_programs', ['id' => $columns['pursuit_id']]);
        $host = isset($columns['host_person_id'])
        ? $this->row('sis_persons', ['id' => $columns['host_person_id']])
        : null;
        if (
            $student === null || ($pursuit['student_id'] ?? null) !== $student['id'] ||
            $this->row('sis_persons', ['id' => $student['person_id']]) === null ||
            (isset($columns['host_person_id']) && $host === null)
        ) {
            throw new CorruptHistoryException();
        }
        return [$student, $pursuit, $host];
    }
}
