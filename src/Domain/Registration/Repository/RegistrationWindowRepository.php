<?php

declare(strict_types=1);

namespace Domain\Registration\Repository;

use Domain\Shared\ValueObject\EntityId;

interface RegistrationWindowRepository
{
    public function term(EntityId $term): array;
    public function current(EntityId $term): ?array;
    /** The current window row under a shared lock, for a registration that reads it without changing it. */
    public function currentShared(EntityId $term): ?array;
    /** Exclusive term lock: publishing or changing the window. */
    public function lock(EntityId $term): void;
    /** Shared term lock: a registration decision that reads the window. Publication waits for it. */
    public function share(EntityId $term): void;
    public function publish(
        EntityId $term,
        array $definition,
        array $reference,
    ): void;
}
