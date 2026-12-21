<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of a hiatus record’s history. */
final readonly class StudentHiatusHistoryQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $id,
        public ?EntityId $after = null,
    ) {
    }
}
