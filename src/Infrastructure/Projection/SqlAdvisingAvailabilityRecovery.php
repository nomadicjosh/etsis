<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Access\Repository\AccessRepository;
use Domain\Advising\AdvisingAvailability;
use Domain\Advising\AppointmentTime;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlAdvisingAvailabilityRepository;
use Infrastructure\Persistence\Repository\SqlAdvisingAvailabilitySeriesRepository;
use Infrastructure\Persistence\SqlAdvisingRecoveryCopies;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlAdvisingAvailabilityRecovery
{
    private const string WINDOWS = 'sis_advising_availability';
    private const string SERIES = 'sis_advising_availability_series';
    private SqlAdvisingRecoveryCopies $copies;

    public function __construct(
        private SqlRecords $sql,
        private SqlAdvisingAvailabilityRepository $windows,
        private SqlAdvisingAvailabilitySeriesRepository $series,
        private AccessRepository $roles,
        private AdmissionsRepository $admissions,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->copies = new SqlAdvisingRecoveryCopies($sql, $transactions);
    }

    public function run(EntityId $id, bool $series, bool $apply): string
    {
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        return $this->transactions->run(function () use ($id, $series, $apply, $window): string {
            if ($apply) {
                $this->roles->lock();
            }
            $selected = $this->prepare($series ? self::SERIES : self::WINDOWS, $id->value);
            if ($selected === null) {
                return 'not_found';
            }

            $plans = $members = [];
            [$item, $plan] = $selected;
            $facts = $item->facts();
            $parentId = $series ? $id->value : ($facts['series_id'] ?? null);
            if ($parentId === null) {
                $members[$id->value] = $item;
                $plans[] = $plan;
            } else {
                [$parent, $plans[]] = $series
                    ? $selected
                    : ($this->prepare(self::SERIES, $parentId) ?? throw new CorruptHistoryException());
                $parentFacts = $parent->facts();
                if (!$series && !in_array($id->value, array_column($parentFacts['windows'], 'id'), true)) {
                    throw new CorruptHistoryException();
                }
                foreach ($parentFacts['windows'] as $ref) {
                    [$member, $plans[]] = !$series && $ref['id'] === $id->value
                        ? $selected
                        : ($this->prepare(self::WINDOWS, $ref['id']) ?? throw new CorruptHistoryException());
                    $parent->assertMember($member, $ref);
                    $members[$ref['id']] = $member;
                }
            }
            $host = new EntityId($facts['host_person_id']);
            if ($apply) {
                $this->admissions->lockPerson($host);
            }
            $person = $this->row('sis_persons', $host->value) ?? throw new CorruptHistoryException();

            $changed = false;
            foreach ($plans as [$table, $before, $copy, $columns]) {
                $this->assertBoundary($table, $columns['id'], $before, $copy);
                $changed = !$this->matches($before, $columns) || $changed;
            }
            if ($changed && $this->hasConflict($host, $members)) {
                return 'schedule_conflict';
            }
            if ($apply) {
                foreach ($plans as [$table, $before, $copy, $columns]) {
                    if ($before === null) {
                        $this->sql->insert($table, $columns);
                    } elseif (!$this->matches($before, $columns)) {
                        if (
                            $this->sql->update(
                                $table,
                                $columns,
                                ['id' => $columns['id'], 'version' => $before['version']],
                            ) !== 1
                        ) {
                            throw new ConcurrentModificationException();
                        }
                    }
                }
            }
            foreach ($plans as [$table, $before, $copy, $columns]) {
                $this->assertBoundary($table, $columns['id'], $apply ? $columns + ($before ?? []) : $before, $copy);
            }
            if (
                $this->row('sis_persons', $host->value) !== $person ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function prepare(string $table, string $id): ?array
    {
        $before = $this->row($table, $id);
        $copy = $this->copies->read($table, $id);
        if ($before === null && $copy === null) {
            return null;
        }
        $series = $table === self::SERIES;
        [$item, $sealed] = $this->copies->recover(
            $before,
            $copy,
            $series ? $this->series->retained(...) : $this->windows->retained(...),
        );
        $columns = ($series ? SqlAdvisingAvailabilitySeriesRepository::columns($item)
            : SqlAdvisingAvailabilityRepository::columns($item)) + ['sealed_data' => $sealed];
        if ($columns['id'] !== $id || ($before !== null && array_diff_key($columns, $before) !== [])) {
            throw new CorruptHistoryException();
        }
        return [$item, [$table, $before, $copy, $columns]];
    }

    private function assertBoundary(string $table, string $id, ?array $expected, ?array $copy): void
    {
        if (!$this->matches($this->row($table, $id), $expected) || $this->copies->read($table, $id) !== $copy) {
            throw new ConcurrentModificationException();
        }
    }

    /** @param array<string, AdvisingAvailability> $members */
    private function hasConflict(EntityId $host, array $members): bool
    {
        $excluded = array_keys($members);
        foreach ($members as $member) {
            $facts = $member->facts();
            $time = $facts['time'];
            if (
                $facts['status'] === 'open' &&
                $this->windows->conflictExcept(
                    $host,
                    new AppointmentTime($time['start'], $time['end'], $time['timezone']),
                    $excluded,
                )
            ) {
                return true;
            }
        }
        return false;
    }

    private function row(string $table, string $id): ?array
    {
        return $this->sql->rows($table, ['id' => $id], 1)[0] ?? null;
    }

    private function matches(?array $row, ?array $expected): bool
    {
        if ($row === null || $expected === null) {
            return $row === $expected;
        }
        foreach ($expected as $key => $value) {
            if (is_int($value) ? (string) $row[$key] !== (string) $value : $row[$key] !== $value) {
                return false;
            }
        }
        return true;
    }
}
