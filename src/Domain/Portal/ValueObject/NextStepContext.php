<?php

declare(strict_types=1);

namespace Domain\Portal\ValueObject;

use DateTimeImmutable;
use Domain\Shared\ValueObject\EntityId;

/** The verified signed-in owner a next-steps read is scoped to. Sources read only this person's records. */
final readonly class NextStepContext
{
    /** @param list<EntityId> $students */
    public function __construct(
        public EntityId $actor,
        public EntityId $person,
        public array $students,
        public DateTimeImmutable $now,
    ) {
    }
}
