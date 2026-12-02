<?php

declare(strict_types=1);

namespace Domain\Aid\Repository;

use Domain\Shared\ValueObject\EntityId;

interface PellAwardRepository
{
    public function find(EntityId $id): ?array;
    /** Routing headers only; each candidate must be verified against its actual protected award. */
    public function page(?int $year, ?EntityId $after = null): array;
    public function save(EntityId $id, array $row, int $expected): void;
}
