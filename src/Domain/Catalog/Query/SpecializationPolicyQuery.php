<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A program's component selection policy and the institutional limits. */
final readonly class SpecializationPolicyQuery implements Query
{
    public function __construct(
        public EntityId $program,
    ) {
    }
}
