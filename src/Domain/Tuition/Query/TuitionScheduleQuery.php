<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One tuition schedule with its current version. */
final readonly class TuitionScheduleQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
