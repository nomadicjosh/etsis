<?php

declare(strict_types=1);

namespace Domain\User\Repository;

use Domain\Shared\ValueObject\EntityId;

/** Operational security configuration and credential-free accepted command receipts. */
interface InstitutionalSsoSettingsRepository
{
    public function settings(string $provider, bool $lock = false): array;
    public function save(array $row, int $expectedVersion): void;
    public function receipt(EntityId $operation): ?array;
    public function accept(array $receipt): void;
}
