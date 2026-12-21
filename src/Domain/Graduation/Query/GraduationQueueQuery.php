<?php

declare(strict_types=1);

namespace Domain\Graduation\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of the graduation queue. */
final readonly class GraduationQueueQuery implements Query
{
    public function __construct(
        public ?EntityId $after = null,
    ) {
    }
}
