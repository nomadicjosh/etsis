<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The return a commit recorded, as the commit answers it; records nothing. */
final readonly class CommittedHiatusReturnQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $hiatus,
        public EntityId $operation,
    ) {
    }
}
