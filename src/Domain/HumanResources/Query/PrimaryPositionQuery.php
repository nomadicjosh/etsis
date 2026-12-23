<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** An employee's primary position. */
final readonly class PrimaryPositionQuery implements Query
{
    public function __construct(
        public EntityId $employee,
    ) {
    }
}
