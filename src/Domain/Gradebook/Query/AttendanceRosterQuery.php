<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use DateTimeImmutable;
use Domain\Shared\ValueObject\EntityId;

/** One page of a section's dated class register. */
final readonly class AttendanceRosterQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public ?DateTimeImmutable $heldOn,
        public string $search,
        public string $state,
        public ?EntityId $after,
    ) {
    }
}
