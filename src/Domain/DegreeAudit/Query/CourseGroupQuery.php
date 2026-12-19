<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A course group draft with its course details and planning summary. */
final readonly class CourseGroupQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
