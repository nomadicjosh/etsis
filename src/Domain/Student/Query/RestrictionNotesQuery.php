<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of a hold’s notes. */
final readonly class RestrictionNotesQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public ?EntityId $after = null,
    ) {
    }
}
