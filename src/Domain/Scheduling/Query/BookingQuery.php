<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One booking with its meetings, category and section. */
final readonly class BookingQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
