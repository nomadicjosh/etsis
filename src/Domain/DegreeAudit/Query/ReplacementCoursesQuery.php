<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Courses that may replace a requirement. */
final readonly class ReplacementCoursesQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public string $search,
        public ?EntityId $after = null,
        public ?EntityId $specialization = null,
    ) {
    }
}
