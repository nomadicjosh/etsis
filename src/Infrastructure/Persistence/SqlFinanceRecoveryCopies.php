<?php

declare(strict_types=1);

namespace Infrastructure\Persistence;

use Domain\Communications\Service\MessageCipher;
use Domain\Gradebook\ValueObject\PublishedGradeId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

final readonly class SqlFinanceRecoveryCopies
{
    private const string COPIES = 'sis_finance_recovery_copies';
    private const array SCOPES = [
        'policy' => 'sis_service_fee_policies',
        'payment' => 'sis_portal_payments',
        'receipt' => 'sis_payment_receipts',
    ];

    public function __construct(
        private SqlRecords $sql,
        private MessageCipher $cipher,
        private UnitOfWork $transactions,
    ) {
    }

    public function insert(string $scope, array $row): void
    {
        $table = self::table($scope);
        $id = new EntityId($row['id']);
        $key = self::key($scope, $id);
        $this->transactions->run(function () use ($scope, $row, $id, $key, $table): void {
            $this->sql->insert($table, $row);
            $this->sql->insert(self::COPIES, [
                'id' => $key, 'sealed_row' => $this->seal($scope, $this->row($table, $id->value)),
            ]);
        });
    }

    public function update(string $scope, EntityId $id, array $changes, array $criteria): int
    {
        $table = self::table($scope);
        $key = self::key($scope, $id);
        return $this->transactions->run(function () use ($scope, $id, $changes, $criteria, $key, $table): int {
            $before = $this->sql->current($table, $id->value);
            if ($before === null) {
                return 0;
            }
            $copy = $this->sql->current(self::COPIES, $key);
            if ($copy !== null && $this->open($scope, $id, $copy) !== $before) {
                throw new CorruptHistoryException();
            }
            $count = $this->sql->update($table, $changes, ['id' => $id->value] + $criteria);
            if ($count !== 1) {
                return $count;
            }
            $sealed = $this->seal($scope, $this->row($table, $id->value));
            if ($copy === null) {
                $this->sql->insert(self::COPIES, ['id' => $key, 'sealed_row' => $sealed]);
            } else {
                $this->sql->update(self::COPIES, ['sealed_row' => $sealed], ['id' => $key]);
            }
            return 1;
        });
    }

    public function assertPolicyAvailable(EntityId $id, ?array $row): void
    {
        $copy = $this->row(self::COPIES, self::key('policy', $id));
        if ($copy !== null && $this->open('policy', $id, $copy) !== $row) {
            throw new CorruptHistoryException();
        }
    }

    public function recover(string $scope, EntityId $id, bool $apply, MaintenanceMode $maintenance): string
    {
        $table = self::table($scope);
        $key = self::key($scope, $id);
        $window = $apply ? $maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }

        return $this->transactions->run(function () use (
            $scope,
            $id,
            $apply,
            $maintenance,
            $window,
            $table,
            $key,
        ): string {
            $before = $apply ? $this->sql->current($table, $id->value) : $this->row($table, $id->value);
            $copy = $apply ? $this->sql->current(self::COPIES, $key) : $this->row(self::COPIES, $key);
            if ($copy === null) {
                return 'no_recovery_copy';
            }
            $wanted = $this->open($scope, $id, $copy);
            $changed = $before !== $wanted;
            if ($apply && $changed) {
                $data = array_map(static fn (mixed $value): mixed => is_bool($value) ? (int) $value : $value, $wanted);
                if ($before === null) {
                    $this->sql->insert($table, $data);
                } elseif ($this->sql->update($table, $data, ['id' => $id->value]) !== 1) {
                    throw new ConcurrentModificationException();
                }
            }
            if (
                $this->row($table, $id->value) !== ($apply ? $wanted : $before) ||
                $this->row(self::COPIES, $key) !== $copy ||
                ($window !== null && $window->revision() !== $maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private static function table(string $scope): string
    {
        return self::SCOPES[$scope] ?? throw new InvalidArgumentException();
    }

    private static function key(string $scope, EntityId $id): string
    {
        return PublishedGradeId::forVersion($id, 'finance-recovery:' . $scope)->value;
    }

    private function row(string $table, string $id): ?array
    {
        return $this->sql->rows($table, ['id' => $id], 1)[0] ?? null;
    }

    private function seal(string $scope, array $row): string
    {
        return $this->cipher->seal(json_encode([
            'type' => 'finance-recovery-v1', 'scope' => $scope, 'row' => $row,
        ], JSON_THROW_ON_ERROR));
    }

    private function open(string $scope, EntityId $id, array $copy): array
    {
        $data = json_decode($this->cipher->open($copy['sealed_row']), true, 8, JSON_THROW_ON_ERROR);
        if (
            ($data['type'] ?? null) !== 'finance-recovery-v1' || ($data['scope'] ?? null) !== $scope ||
            ($data['row']['id'] ?? null) !== $id->value
        ) {
            throw new CorruptHistoryException();
        }
        return $data['row'];
    }
}
