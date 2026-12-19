<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Working scores in one of the signed-in student's sections; not final grade evidence. */
final readonly class CourseworkOverviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
    ) {
    }
}
