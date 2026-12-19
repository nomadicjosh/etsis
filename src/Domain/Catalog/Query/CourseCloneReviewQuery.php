<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** What a draft copy of a course would carry over. */
final readonly class CourseCloneReviewQuery implements Query
{
    public function __construct(
        public EntityId $source,
    ) {
    }
}
