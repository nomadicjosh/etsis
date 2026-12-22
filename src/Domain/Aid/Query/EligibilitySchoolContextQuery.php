<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads the school context of a review. */
final readonly class EligibilitySchoolContextQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
