<?php

declare(strict_types=1);

namespace Domain\Portal\Repository;

use Domain\Shared\ValueObject\EntityId;

interface PaymentRepository
{
    /** @return array<string, mixed>|null */
    public function find(EntityId $id): ?array;
    public function forIntent(string $intent): array;
    public function rememberIntent(EntityId $id, string $intent): void;

    /** @return array<string, mixed>|null */
    public function active(EntityId $account, int $now): ?array;

    public function openPayers(EntityId $account, int $now): int;

    public function activeFee(EntityId $fee, int $now): ?array;

    public function hasFeeAttempt(EntityId $fee): bool;

    /** @param array<string, scalar|null> $record */
    public function add(EntityId $id, array $record): void;

    public function lock(EntityId $id): void;

    public function attach(EntityId $id, string $session, string $encryptedUrl, ?string $sealedGateway = null): void;

    public function paid(EntityId $id, ?string $sealedGateway = null): void;

    public function expire(EntityId $id): void;
    public function cancelled(EntityId $id, ?string $sealedGateway = null): void;
    public function wake(EntityId $id, int $now): void;
    public function claim(int $now): ?array;
    public function finish(EntityId $id, int $version, string $state, int $dueAt): void;
    public function work(EntityId $id): ?array;
    public function forTarget(string $field, EntityId $target, ?EntityId $after = null): array;
}
