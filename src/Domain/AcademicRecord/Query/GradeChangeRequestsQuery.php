<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of pending grade-change requests. */
final readonly class GradeChangeRequestsQuery implements Query
{
    public function __construct(
        public ?EntityId $after,
    ) {
    }
}
