<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Read a student record. */
final readonly class StudentRecordQuery implements Query
{
    public function __construct(
        public EntityId $student,
    ) {
    }
}
