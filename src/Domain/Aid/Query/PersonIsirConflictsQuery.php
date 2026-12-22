<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of a person’s conflicting ISIR applications. */
final readonly class PersonIsirConflictsQuery implements Query
{
    public function __construct(
        public EntityId $person,
        public ?EntityId $after = null,
    ) {
    }
}
