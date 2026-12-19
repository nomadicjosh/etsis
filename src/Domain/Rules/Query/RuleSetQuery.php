<?php

declare(strict_types=1);

namespace Domain\Rules\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One saved rule group. */
final readonly class RuleSetQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
