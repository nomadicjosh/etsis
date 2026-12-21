<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The section a booking may be planned for. */
final readonly class BookingSectionContextQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
