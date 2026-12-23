<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One employee position. */
final readonly class EmployeePositionQuery implements Query
{
    public function __construct(
        public EntityId $employee,
        public EntityId $id,
    ) {
    }
}
