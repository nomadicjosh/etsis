<?php

declare(strict_types=1);

namespace Domain\Transcript\Repository;

use Domain\Shared\ValueObject\EntityId;

interface TranscriptDesignRepository
{
    public function find(EntityId $id): ?array;
    public function byCode(string $code): ?array;
    public function page(?EntityId $after = null): array;
    public function active(): array;
    public function save(EntityId $id, array $data, int $expected): void;
}
