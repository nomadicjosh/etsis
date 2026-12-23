<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One building. */
final readonly class BuildingQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
