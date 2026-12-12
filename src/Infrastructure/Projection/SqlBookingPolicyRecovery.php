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
use Infrastructure\Persistence\SqlAdvisingRecoveryCopies;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;

final readonly class SqlBookingPolicyRecovery
{
    private SqlAdvisingRecoveryCopies $copies;

    public function __construct(
        private SqlRecords $sql,
        private SqlBookingPolicyRepository $records,
        private AccessRepository $roles,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->copies = new SqlAdvisingRecoveryCopies($sql, $transactions);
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
            $before = $this->inventory(SqlBookingPolicyRepository::LIVE, $limit);
            $copies = $this->inventory(SqlBookingPolicyRepository::COPIES, $limit);
            $ids = array_keys($before + $copies);
            if (count($ids) > $limit) {
                throw new HistoryReadLimitException();
            }
            if ($ids === []) {
                return 'unrecorded';
            }
            $expected = $positions = $changed = [];
            foreach ($ids as $id) {
                $budget->checkTime();
                $live = $before[$id] ?? null;
                $copy = $copies[$id] ?? null;
                [$policy, $sealed] = $this->copies->recover($live, $copy, $this->records->retained(...));
                $facts = $policy->facts();
                $revision = $facts['revision'];
                if (
                    $facts['id'] !== $id || isset($positions[$revision]) ||
                    ($copy !== null && (string) $copy['revision'] !== (string) $revision)
                ) {
                    throw new CorruptHistoryException();
                }
                $positions[$revision] = true;
                $expected[$id] = ['id' => $id, 'revision' => $revision, 'sealed_data' => $sealed];
                if (!$this->same($live, $expected[$id])) {
                    $changed[$id] = $expected[$id];
                }
            }
            ksort($positions, SORT_NUMERIC);
            if (array_keys($positions) !== range(1, count($ids))) {
                throw new CorruptHistoryException();
            }

            if ($apply && $changed !== []) {
                $this->restore($before, $changed, $budget);
            }
            $after = $this->inventory(SqlBookingPolicyRepository::LIVE, $limit);
            if ($apply) {
                ksort($expected, SORT_STRING);
                if (array_keys($after) !== array_keys($expected)) {
                    throw new ConcurrentModificationException();
                }
                foreach ($expected as $id => $row) {
                    $budget->checkTime();
                    if (!$this->same($after[$id], $row)) {
                        throw new ConcurrentModificationException();
                    }
                }
            }
            if (
                (!$apply && $after !== $before) ||
                $this->inventory(SqlBookingPolicyRepository::COPIES, $limit) !== $copies ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            return $changed === [] ? 'ready' : ($apply ? 'applied' : 'needs_reconciliation');
        });
    }

    private function inventory(string $table, int $limit): array
    {
        $q = $this->sql->quote(...);
        $rows = $this->sql->fetch(
            'SELECT * FROM ' . $q($table) . ' ORDER BY ' . $q('id'),
            [],
            $limit + 1,
        );
        if (count($rows) > $limit) {
            throw new HistoryReadLimitException();
        }
        return array_column($rows, null, 'id');
    }

    private function restore(array $before, array $changed, HistoryReadBudget $budget): void
    {
        $table = SqlBookingPolicyRepository::LIVE;
        // Park damaged routes first to free any revision numbers needed by restored rows.
        $occupied = array_fill_keys(array_column($before, 'revision'), true);
        $temporary = 0;
        $parked = [];
        foreach ($changed as $id => $wanted) {
            $budget->checkTime();
            $live = $before[$id] ?? null;
            if ($live === null || (string) $live['revision'] === (string) $wanted['revision']) {
                continue;
            }
            do {
                --$temporary;
            } while (isset($occupied[$temporary]));
            if (
                $this->sql->update($table, ['revision' => $temporary], [
                'id' => $id, 'revision' => $live['revision'],
                ]) !== 1
            ) {
                throw new ConcurrentModificationException();
            }
            $parked[$id] = $temporary;
        }
        foreach ($changed as $id => $wanted) {
            $budget->checkTime();
            if (!isset($before[$id])) {
                $this->sql->insert($table, $wanted);
            } elseif (
                $this->sql->update($table, $wanted, [
                'id' => $id, 'revision' => $parked[$id] ?? $before[$id]['revision'],
                ]) !== 1
            ) {
                throw new ConcurrentModificationException();
            }
        }
    }

    private function same(?array $actual, array $expected): bool
    {
        return $actual !== null && $actual['id'] === $expected['id']
        && (string) $actual['revision'] === (string) $expected['revision']
        && $actual['sealed_data'] === $expected['sealed_data'];
    }
}
