<?php

declare(strict_types=1);

namespace Domain\Aid\Repository;

use Domain\Shared\ValueObject\EntityId;

interface FederalExchangeRepository
{
    public function find(EntityId $id): ?array;
    /** Bounded discovery headers only; each visible result requires protected parent/child verification. */
    public function page(?int $year, ?EntityId $after = null): array;
    public function documentExists(string $documentId): bool;
    public function save(EntityId $id, array $row, int $expected): void;
}
