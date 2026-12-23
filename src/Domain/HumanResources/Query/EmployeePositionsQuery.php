<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of an employee's positions. */
final readonly class EmployeePositionsQuery implements Query
{
    public function __construct(
        public EntityId $employee,
        public ?EntityId $after,
    ) {
    }
}
