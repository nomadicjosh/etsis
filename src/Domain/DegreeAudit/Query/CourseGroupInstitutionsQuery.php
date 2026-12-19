<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Transfer institutions a course group may name. */
final readonly class CourseGroupInstitutionsQuery implements Query
{
    public function __construct(
        public string $search = "",
        public ?EntityId $after = null,
    ) {
    }
}
