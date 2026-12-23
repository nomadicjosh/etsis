<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The signed launch address for the signed-in member; records nothing. */
final readonly class OnlineMeetingLaunchQuery implements Query
{
    public function __construct(
        public EntityId $term,
        public EntityId $occurrence,
    ) {
    }
}
