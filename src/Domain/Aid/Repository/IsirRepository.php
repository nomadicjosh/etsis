<?php

declare(strict_types=1);

namespace Domain\Aid\Repository;

use Domain\Shared\ValueObject\EntityId;

interface IsirRepository
{
    public function find(EntityId $id): ?array;
    public function page(?EntityId $after = null): array;
    public function save(EntityId $id, array $data, int $expected): void;
}
