<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Search the published courses a recorded attempt may be matched to. */
final readonly class AcademicCourseSearchQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        public string $search,
        public ?EntityId $after,
    ) {
    }
}
