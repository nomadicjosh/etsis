<?php

declare(strict_types=1);

namespace Domain\Payments\Repository;

use Domain\Shared\ValueObject\EntityId;

interface SettlementRepository
{
    public function find(EntityId $id): ?array;
    public function journal(EntityId $id): ?array;
    public function journals(string $currency, ?EntityId $after = null): array;
    public function page(?EntityId $after = null): array;
    public function save(EntityId $id, array $data, int $expected): void;
    public function accounts(
        string $currency,
        string $kind,
        ?EntityId $after = null,
    ): array;
}
