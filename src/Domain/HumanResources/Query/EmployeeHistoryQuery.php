<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of employment history. */
final readonly class EmployeeHistoryQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public int $after,
        public ?int $through,
    ) {
    }
}
