<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The final grades that may be chosen for a student in a section. */
final readonly class GradeChoicesQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public ?EntityId $assignment,
        public EntityId $enrollment,
    ) {
    }
}
