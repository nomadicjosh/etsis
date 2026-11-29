<?php

declare(strict_types=1);

namespace Domain\Aid\Repository;

use Domain\Shared\ValueObject\EntityId;

interface SapAssessmentRepository
{
    public function find(EntityId $id): ?array;
    public function page(?EntityId $student = null, ?EntityId $after = null): array;
    public function save(EntityId $id, array $row, int $expected): void;
    public function term(EntityId $id): array;
    public function choices(string $kind, ?EntityId $student = null, ?EntityId $after = null): array;
    public function lockTerm(EntityId $id): void;
}
