<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Completed work for a course that a placement may name. */
final readonly class PlacementWorkQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public EntityId $course,
        public ?EntityId $specialization = null,
    ) {
    }
}
