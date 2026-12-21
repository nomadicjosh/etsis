<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One grade-change request. */
final readonly class GradeChangeRequestQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
