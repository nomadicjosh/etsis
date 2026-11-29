<?php

declare(strict_types=1);

namespace Domain\Scheduling\Repository;

use Domain\Shared\ValueObject\EntityId;

/** Operational configuration and external-delivery receipts. No academic facts or raw queue payloads. */
interface OnlineMeetingRepository
{
    public function host(EntityId $person, EntityId $connection): ?array;
    public function hostLinks(EntityId $person): array;
    public function saveHost(array $row, int $expected): void;
    public function connections(): array;
    public function connection(EntityId $id, bool $lock = false): ?array;
    public function referenced(EntityId $connection): bool;
    public function saveConnection(array $row, int $expected): void;
    public function lockSection(EntityId $section): void;
    public function policy(EntityId $section): ?array;
    public function savePolicy(array $policy, int $expected): void;
    public function lock(EntityId $id): void;
    public function find(EntityId $id): ?array;
    public function occurrence(EntityId $id): ?array;
    public function add(array $row): void;
    public function save(array $row, int $expected): void;
    public function booking(EntityId $booking): array;
    public function page(EntityId $section, ?EntityId $after = null): array;
    public function candidates(string $now): array;
    public function markers(array $occurrences): array;
}
