<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Whether the signed-in member may join a meeting now. */
final readonly class OnlineMeetingJoinQuery implements Query
{
    public function __construct(
        public EntityId $term,
        public EntityId $occurrence,
    ) {
    }
}
