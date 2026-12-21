<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Course groups a course version may be placed in. */
final readonly class PlacementGroupsQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public EntityId $course,
        public EntityId $version,
        public ?EntityId $specialization = null,
    ) {
    }
}
