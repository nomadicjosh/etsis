<?php

declare(strict_types=1);

namespace Domain\Aid\Repository;

use Domain\Shared\ValueObject\EntityId;

interface AttendanceBudgetRepository
{
    public function find(EntityId $id): ?array;
    public function page(string $kind, ?EntityId $account = null, ?EntityId $after = null): array;
    public function save(EntityId $id, array $row, int $expected): void;
    public function term(EntityId $id): array;
    public function terms(?EntityId $after = null): array;
    public function account(EntityId $id): array;
    public function lockTerm(EntityId $id): void;
}
