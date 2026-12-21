<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One hiatus record of a student. */
final readonly class StudentHiatusQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $id,
    ) {
    }
}
