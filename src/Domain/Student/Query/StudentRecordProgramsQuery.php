<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Read a page of a student's programs. */
final readonly class StudentRecordProgramsQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public ?EntityId $after = null,
    ) {
    }
}
