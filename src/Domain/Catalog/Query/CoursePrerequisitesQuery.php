<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A course's current prerequisite policy with its edit revision. */
final readonly class CoursePrerequisitesQuery implements Query
{
    public function __construct(
        public EntityId $course,
    ) {
    }
}
