<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One gradebook assignment. */
final readonly class AssignmentQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
