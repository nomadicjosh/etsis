<?php

declare(strict_types=1);

namespace Domain\Aid\Repository;

use Domain\Shared\ValueObject\EntityId;

interface AidRepository
{
    public function find(string $kind, EntityId $id): ?array;
    public function page(
        string $kind,
        ?EntityId $account = null,
        ?EntityId $after = null,
    ): array;
    public function save(
        string $kind,
        EntityId $id,
        array $data,
        int $expected,
    ): void;
    public function account(EntityId $id): ?array;
    public function termCode(EntityId $id): string;
    public function chart(string $currency, ?EntityId $after = null): array;

    /**
     * The student's packages still offered and awaiting their decision, newest first.
     *
     * @return list<array{id: string, account_id: string}>
     */
    public function offeredPackages(EntityId $student, int $limit): array;
}
