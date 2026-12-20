<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of tuition schedules after the given one. */
final readonly class TuitionSchedulesQuery implements Query
{
    public function __construct(
        public ?EntityId $after = null,
    ) {
    }
}
