<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Bookings on the room calendar. */
final readonly class BookingCalendarQuery implements Query
{
    public function __construct(
        public ?string $date,
        public ?EntityId $building,
        public string $search,
        public string $view,
        public ?EntityId $category,
        public string $location,
    ) {
    }
}
