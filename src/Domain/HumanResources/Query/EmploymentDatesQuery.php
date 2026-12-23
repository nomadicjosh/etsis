<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** An employee's employment periods. */
final readonly class EmploymentDatesQuery implements Query
{
    public function __construct(
        public EntityId $employee,
    ) {
    }
}
