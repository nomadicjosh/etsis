<?php

declare(strict_types=1);

namespace Domain\Aid\Repository;

use Domain\Shared\ValueObject\EntityId;

interface SapOutcomeRepository
{
    public function find(EntityId $id): ?array;
    public function page(EntityId $student, ?EntityId $after = null): array;
    public function save(EntityId $id, array $row, int $expected): void;
}
