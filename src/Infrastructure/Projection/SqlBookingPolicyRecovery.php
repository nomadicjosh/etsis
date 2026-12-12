<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Access\Repository\AccessRepository;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Infrastructure\Persistence\Repository\SqlBookingPolicyRepository;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;

final readonly class SqlBookingPolicyRecovery
{
    private const string TABLE = 'sis_advising_booking_policies';

    public function __construct(
        private SqlRecords $sql,
        private SqlBookingPolicyRepository $records,
        private AccessRepository $roles,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
    }

    public function run(bool $apply, int $limit): string
    {
        if ($limit < 1 || $limit > 2000) {
            throw new InvalidArgumentException();
        }
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        return $this->transactions->run(function () use ($apply, $window, $limit): string {
            if ($apply) {
                $this->roles->lock();
            }
            $budget = new HistoryReadBudget(maximumMilliseconds: 5000);
            $before = $this->inventory($limit);
            $positions = $changed = [];
            foreach ($before as $id => $row) {
                $budget->checkTime();
                $facts = $this->records->retained($row)->facts();
                if ($facts['id'] !== $id || isset($positions[$facts['revision']])) {
                    throw new CorruptHistoryException();
                }
                $positions[$facts['revision']] = true;
                if ((int) $row['revision'] !== $facts['revision']) {
                    $changed[$id] = $facts['revision'];
                }
            }
            if ($before === []) {
                return 'unrecorded';
            }
            ksort($positions, SORT_NUMERIC);
            if (array_keys($positions) !== range(1, count($before))) {
                throw new CorruptHistoryException();
            }

            $expected = $before;
            if ($apply && $changed !== []) {
                // Park only damaged routes inside the transaction so swapped revisions can be restored atomically.
                $occupied = array_fill_keys(array_column($before, 'revision'), true);
                $temporary = 0;
                $parked = [];
                foreach ($changed as $id => $revision) {
                    do {
                        --$temporary;
                    } while (isset($occupied[$temporary]));
                    $budget->checkTime();
                    $this->move($id, (int) $before[$id]['revision'], $temporary);
                    $parked[$id] = $temporary;
                }
                foreach ($changed as $id => $revision) {
                    $budget->checkTime();
                    $this->move($id, $parked[$id], $revision);
                    $expected[$id]['revision'] = is_int($before[$id]['revision']) ? $revision : (string) $revision;
                }
            }
            if (
                $this->inventory($limit) !== $expected ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            return $changed === [] ? 'ready' : ($apply ? 'applied' : 'needs_reconciliation');
        });
    }

    private function inventory(int $limit): array
    {
        $q = $this->sql->quote(...);
        $rows = $this->sql->fetch(
            'SELECT * FROM ' . $q(self::TABLE) . ' ORDER BY ' . $q('id'),
            [],
            $limit + 1,
        );
        if (count($rows) > $limit) {
            throw new HistoryReadLimitException();
        }
        return array_column($rows, null, 'id');
    }

    private function move(string $id, int $from, int $to): void
    {
        if ($this->sql->update(self::TABLE, ['revision' => $to], ['id' => $id, 'revision' => $from]) !== 1) {
            throw new ConcurrentModificationException();
        }
    }
}
