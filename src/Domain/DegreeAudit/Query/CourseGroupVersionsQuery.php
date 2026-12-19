<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of a course group's publication history. */
final readonly class CourseGroupVersionsQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public ?string $cursor = null,
    ) {
    }
}
