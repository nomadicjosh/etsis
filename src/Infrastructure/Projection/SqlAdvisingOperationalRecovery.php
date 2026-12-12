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
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlAdvisingOperationalRecovery
{
    public function __construct(
        private SqlRecords $sql,
        private MessageCipher $cipher,
        private SqlAdvisingAppointmentRepository $appointments,
        private AccessRepository $roles,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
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
            if ($before === null) {
                return 'not_found';
            }

            $item = $appointment ? $this->appointments->retained($before)
                : AdvisingCheckInStorage::retained($before, $this->cipher);
            $columns = $appointment ? SqlAdvisingAppointmentRepository::columns($item)
                : AdvisingCheckInStorage::columns($item);
            if ($columns['id'] !== $id->value || array_diff_key($columns, $before) !== []) {
                throw new CorruptHistoryException();
            }
            $identity = $this->identity($columns);
            $changed = false;
            foreach ($columns as $column => $value) {
                if (is_int($value) ? (string) $value !== (string) $before[$column] : $value !== $before[$column]) {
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
            if (
                $apply && $changed &&
                $this->sql->update($table, $columns, $key + ['version' => $before['version']]) !== 1
            ) {
                throw new ConcurrentModificationException();
            }
            $after = $this->row($table, $key);
            $expected = $apply ? array_replace($before, $columns) : $before;
            if (
                $after === null ||
                array_diff_key($after, ['version' => true]) !== array_diff_key($expected, ['version' => true]) ||
                (string) $after['version'] !== (string) $expected['version'] ||
                $this->identity($columns) !== $identity ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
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
