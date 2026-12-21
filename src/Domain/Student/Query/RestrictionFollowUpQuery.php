<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A hold’s follow-up assignment. */
final readonly class RestrictionFollowUpQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
