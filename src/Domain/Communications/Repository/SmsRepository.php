<?php

declare(strict_types=1);

namespace Domain\Communications\Repository;

use Domain\Shared\ValueObject\EntityId;

/** Encrypted current messaging consent and delivery support, never academic history. */
interface SmsRepository
{
    public function settings(bool $lock = false): array;
    public function saveSettings(array $values, int $version): void;
    public function preference(EntityId $person): ?array;
    public function savePreference(array $values, int $version): void;
    public function personForUser(EntityId $user): EntityId;
    public function owner(EntityId $person, bool $enabled = false): EntityId;
    public function lockPerson(EntityId $person): void;
    public function byPhoneKey(string $key): ?array;
    public function bind(array $row): void;
    public function delivery(EntityId $delivery): ?array;
    public function saveDelivery(array $values, int $version): void;
    /** @param list<string> $ids @return list<array<string,mixed>> */
    public function deliveryStates(array $ids): array;
}
