<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** An employee's timesheet week. */
final readonly class TimesheetWeekQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public ?string $week,
    ) {
    }
}
