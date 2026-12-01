<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Aid\Repository\PellOverpaymentRepository;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlPellOverpaymentRepository implements PellOverpaymentRepository
{
    public function __construct(private SqlRecords $sql)
    {
    }

    public function find(EntityId $id): ?array
    {
        return $this->sql->rows("sis_pell_overpayments", ["id" => $id->value], 1)[0] ?? null;
    }

    public function save(EntityId $id, array $row, int $expected): void
    {
        if ($expected === 0) {
            $this->sql->insert("sis_pell_overpayments", ["id" => $id->value] + $row);
        } elseif (
            $this->sql->update("sis_pell_overpayments", $row, [
                "id" => $id->value,
                "version" => $expected,
            ]) !== 1
        ) {
            throw new ConcurrentModificationException();
        }
    }
}
