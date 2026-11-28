<?php

declare(strict_types=1);

namespace Domain\Payments\Repository;

use Domain\Shared\ValueObject\EntityId;

interface ProcessorStatementRepository
{
    public function find(EntityId $id): ?array;
    public function page(EntityId $owner, ?EntityId $after = null): array;
    public function save(EntityId $id, array $data, int $expected): void;
    public function delete(EntityId $id, int $expected): void;
}
