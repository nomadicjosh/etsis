<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;

/** Choices for the booking calendar. */
final readonly class BookingCalendarContextQuery implements Query
{
    public function __construct()
    {
    }
}
