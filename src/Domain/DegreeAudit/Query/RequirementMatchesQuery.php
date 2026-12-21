<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of requirement matches for a pursuit. */
final readonly class RequirementMatchesQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public ?EntityId $after = null,
    ) {
    }
}
