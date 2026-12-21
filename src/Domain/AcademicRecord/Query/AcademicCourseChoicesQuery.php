<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The course publications a recorded attempt may accept. */
final readonly class AcademicCourseChoicesQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        public ?string $cursor,
        public ?EntityId $course = null,
    ) {
    }
}
