<?php

declare(strict_types=1);

namespace Domain\Tuition\Repository;

use Domain\Shared\ValueObject\EntityId;

interface PaymentPlanRepository
{
    public function find(string $kind, EntityId $id): ?array;
    public function save(
        string $kind,
        EntityId $id,
        array $data,
        int $expected,
    ): void;
    public function templates(?EntityId $after = null): array;
    public function requests(?EntityId $after = null): array;
}
