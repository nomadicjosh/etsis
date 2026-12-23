<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A section's online meeting policy and occurrences. */
final readonly class OnlineMeetingSectionQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public ?EntityId $after = null,
    ) {
    }
}
