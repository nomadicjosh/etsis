<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The recorded result of a course copy. */
final readonly class CourseCloneQuery implements Query
{
    public function __construct(
        public EntityId $operation,
    ) {
    }
}
