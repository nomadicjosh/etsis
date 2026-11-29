<?php

declare(strict_types=1);

namespace Domain\Communications\Repository;

use Domain\Shared\ValueObject\EntityId;

/** Disposable consent and reference-only delivery work; neither is academic history. */
interface NotificationEmailRepository
{
    public function preferences(EntityId $person): ?array;
    public function savePreferences(EntityId $person, int $version, array $values): void;
    public function jobs(EntityId $person, EntityId $owner, ?EntityId $after = null): array;
    public function job(EntityId $id): ?array;
    public function claim(int $now): ?array;
    public function source(array $job): ?array;
    public function beginSend(EntityId $id, int $version, int $now): bool;
    public function finish(EntityId $id, int $version, string $state, int $now): void;
    public function retry(EntityId $id, int $version, int $now): void;
    public function remove(EntityId $id, ?int $version = null): void;
    public function clear(EntityId $person): void;
}
