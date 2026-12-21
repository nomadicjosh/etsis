<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A student's academic work and the pursuits it counts toward. */
final readonly class WorkPursuitPageQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public ?EntityId $after = null,
        public ?EntityId $assignment = null,
    ) {
    }
}
