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
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlAdvisingAvailabilityRecovery
{
    private const string WINDOWS = 'sis_advising_availability';
    private const string SERIES = 'sis_advising_availability_series';

    public function __construct(
        private SqlRecords $sql,
        private SqlAdvisingAvailabilityRepository $windows,
        private SqlAdvisingAvailabilitySeriesRepository $series,
        private AccessRepository $roles,
        private AdmissionsRepository $admissions,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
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
            $target = $this->row($series ? self::SERIES : self::WINDOWS, $id->value);
            if ($target === null) {
                return 'not_found';
            }

            $plans = $members = $data = [];
            if (!$series) {
                $member = $this->windows->retained($target);
                $data = $member->facts();
                $members[$id->value] = $member;
                $plans[] = [self::WINDOWS, $target, SqlAdvisingAvailabilityRepository::columns($member)];
            }
            $parentId = $series ? $id->value : ($data['series_id'] ?? null);
            if ($parentId !== null) {
                $parentRow = $series ? $target : $this->row(self::SERIES, $parentId);
                $parent = $this->series->retained($parentRow ?? throw new CorruptHistoryException());
                $parentFacts = $parent->facts();
                if (
                    $parentFacts['id'] !== $parentId ||
                    (!$series && !in_array($id->value, array_column($parentFacts['windows'], 'id'), true))
                ) {
                    throw new CorruptHistoryException();
                }
                $plans[] = [self::SERIES, $parentRow, SqlAdvisingAvailabilitySeriesRepository::columns($parent)];
                foreach ($parentFacts['windows'] as $ref) {
                    if (isset($members[$ref['id']])) {
                        $parent->assertMember($members[$ref['id']], $ref);
                        continue;
                    }
                    $row = $this->row(self::WINDOWS, $ref['id']) ?? throw new CorruptHistoryException();
                    $member = $this->windows->retained($row);
                    $parent->assertMember($member, $ref);
                    $members[$ref['id']] = $member;
                    $plans[] = [self::WINDOWS, $row, SqlAdvisingAvailabilityRepository::columns($member)];
                }
            }
            $host = new EntityId(($parentFacts ?? $data)['host_person_id']);
            if ($apply) {
                $this->admissions->lockPerson($host);
            }
            $person = $this->row('sis_persons', $host->value) ?? throw new CorruptHistoryException();

            $changed = false;
            foreach ($plans as [$table, $before, $columns]) {
                if ($before['id'] !== $columns['id'] || array_diff_key($columns, $before) !== []) {
                    throw new CorruptHistoryException();
                }
                $changed = !$this->matches($before, $columns) || $changed;
            }
            if ($changed && $this->hasConflict($host, $members)) {
                return 'schedule_conflict';
            }
            foreach ($plans as [$table, $before, $columns]) {
                if (!$this->matches($this->row($table, $before['id']), $before)) {
                    throw new ConcurrentModificationException();
                }
                if ($apply && !$this->matches($before, $columns)) {
                    $key = ['id' => $before['id'], 'version' => $before['version']];
                    if ($this->sql->update($table, $columns, $key) !== 1) {
                        throw new ConcurrentModificationException();
                    }
                }
            }
            foreach ($plans as [$table, $before, $columns]) {
                if (!$this->matches($this->row($table, $before['id']), $apply ? $columns + $before : $before)) {
                    throw new ConcurrentModificationException();
                }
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

    private function matches(?array $row, array $expected): bool
    {
        if ($row === null) {
            return false;
        }
        foreach ($expected as $key => $value) {
            if (is_int($value) ? (string) $row[$key] !== (string) $value : $row[$key] !== $value) {
                return false;
            }
        }
        return true;
    }
}
