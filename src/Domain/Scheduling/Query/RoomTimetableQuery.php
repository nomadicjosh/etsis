<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A room's day or week timetable. */
final readonly class RoomTimetableQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public ?string $date = null,
        public string $view = 'week',
    ) {
    }
}
