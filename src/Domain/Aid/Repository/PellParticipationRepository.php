<?php

declare(strict_types=1);

namespace Domain\Aid\Repository;

use DateTimeImmutable;
use Domain\Aid\ValueObject\PellParticipation;
use Domain\Shared\ValueObject\EntityId;

interface PellParticipationRepository
{
    /** Cheap read used on every Pell request; it does not look for recorded Pell work. */
    public function enabled(): bool;

    /** The current decision and whether Pell work exists; locks the decision inside a transaction. */
    public function participation(): PellParticipation;

    /** Records an attributed change; fails when the decision moved past the expected version. */
    public function change(
        bool $enabled,
        int $expectedVersion,
        EntityId $actor,
        string $reason,
        DateTimeImmutable $at,
    ): void;

    /** @return list<array{enabled: bool, version: int, changed_at: string, reason: string, actor_id: string}> */
    public function changes(int $limit): array;
}
