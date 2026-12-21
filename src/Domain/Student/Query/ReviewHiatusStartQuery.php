<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Enum\HiatusCode;

/** Reviews a new hiatus and its course and activity impact. */
final readonly class ReviewHiatusStartQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public HiatusCode $code,
        public DateRange $dates,
    ) {
    }
}
