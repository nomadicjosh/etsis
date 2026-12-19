<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The signed-in student's own program pursuits, one page at a time. */
final readonly class StudentProgramsQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public ?EntityId $after = null,
    ) {
    }
}
