<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of a course's published definitions. */
final readonly class CoursePublicationVersionsQuery implements Query
{
    public function __construct(
        public EntityId $course,
        public ?string $cursor = null,
    ) {
    }
}
