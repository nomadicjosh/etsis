<?php

declare(strict_types=1);

namespace Domain\Aid\Repository;

use Domain\Shared\ValueObject\EntityId;

interface IsirRepository
{
    public function find(EntityId $id, bool $lock = true): ?array;
    public function page(?EntityId $after = null): array;
    public function people(EntityId $application): array;
    public function indexPeople(EntityId $application, array $people): void;
    public function forPerson(EntityId $person): array;
    public function save(EntityId $id, array $data, int $expected): void;
}
