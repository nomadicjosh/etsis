<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One time entry. */
final readonly class TimeEntryQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
