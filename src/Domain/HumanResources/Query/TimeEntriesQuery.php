<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of an employee's time entries. */
final readonly class TimeEntriesQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public ?EntityId $after,
    ) {
    }
}
