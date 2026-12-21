<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The hold work queue. */
final readonly class RestrictionQueueQuery implements Query
{
    public function __construct(
        public string $search,
        public ?EntityId $after,
        public string $assignment,
        public bool $due,
    ) {
    }
}
