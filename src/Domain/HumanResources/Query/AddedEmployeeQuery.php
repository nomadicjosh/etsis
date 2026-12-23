<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Read back new employment and its institutional id. */
final readonly class AddedEmployeeQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public EntityId $person,
        public string $jobTitle,
    ) {
    }
}
