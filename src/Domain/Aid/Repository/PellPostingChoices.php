<?php

declare(strict_types=1);

namespace Domain\Aid\Repository;

use Domain\Shared\ValueObject\EntityId;

/** Bounded routing/reference choices only. Protected account history supplies monetary facts. */
interface PellPostingChoices
{
    public function account(EntityId $student, EntityId $period): ?array;

    public function counterparts(?EntityId $after = null, string $kind = 'liability'): array;
}
