<?php

declare(strict_types=1);

namespace Domain\Aid\Repository;

use Domain\Shared\ValueObject\EntityId;

interface PellOverpaymentRepository
{
    public function find(EntityId $id): ?array;
    public function save(EntityId $id, array $row, int $expected): void;
}
