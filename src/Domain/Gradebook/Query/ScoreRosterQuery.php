<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of an assignment's score roster. */
final readonly class ScoreRosterQuery implements Query
{
    public function __construct(
        public EntityId $assignment,
        public string $search,
        public string $state,
        public ?EntityId $after,
    ) {
    }
}
