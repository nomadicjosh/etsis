<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One room. */
final readonly class RoomQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
