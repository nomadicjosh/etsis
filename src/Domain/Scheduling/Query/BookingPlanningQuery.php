<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;

/** Defaults for planning a new booking. */
final readonly class BookingPlanningQuery implements Query
{
    public function __construct()
    {
    }
}
