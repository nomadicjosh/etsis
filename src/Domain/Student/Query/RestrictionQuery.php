<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One hold. */
final readonly class RestrictionQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
