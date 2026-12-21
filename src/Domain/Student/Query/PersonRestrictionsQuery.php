<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of a person’s holds. */
final readonly class PersonRestrictionsQuery implements Query
{
    public function __construct(
        public EntityId $person,
        public ?EntityId $after = null,
    ) {
    }
}
