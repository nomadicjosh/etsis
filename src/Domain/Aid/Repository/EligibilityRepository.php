<?php

declare(strict_types=1);

namespace Domain\Aid\Repository;

use Domain\Shared\ValueObject\EntityId;

interface EligibilityRepository
{
    public function find(EntityId $id): ?array;
    public function page(EntityId $student, ?EntityId $after = null): array;
    public function year(EntityId $student, int $year): array;
    public function save(EntityId $id, array $row, int $expected): void;
    public function term(EntityId $id): array;
    public function terms(int $year, ?EntityId $after = null): array;
    public function lockTerm(EntityId $id): void;
}
