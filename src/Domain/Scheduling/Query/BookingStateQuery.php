<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A booking's status and version. */
final readonly class BookingStateQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
