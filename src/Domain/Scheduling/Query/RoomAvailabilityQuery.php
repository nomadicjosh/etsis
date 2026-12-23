<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use DateTimeImmutable;
use Domain\Shared\ValueObject\EntityId;

/** Whether a room is free in a window. */
final readonly class RoomAvailabilityQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
    ) {
    }
}
