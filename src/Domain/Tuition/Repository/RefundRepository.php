<?php

declare(strict_types=1);

namespace Domain\Tuition\Repository;

use Domain\Shared\ValueObject\EntityId;

interface RefundRepository
{
    public function find(string $kind, EntityId $id): ?array;
    public function save(
        string $kind,
        EntityId $id,
        array $data,
        int $expected,
    ): void;
    public function page(
        string $kind,
        ?EntityId $after = null,
        ?EntityId $bill = null,
    ): array;
    public function case(EntityId $id, EntityId $bill, array $data): void;
}
