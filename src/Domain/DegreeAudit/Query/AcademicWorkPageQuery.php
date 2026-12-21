<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of a student's academic work for a pursuit. */
final readonly class AcademicWorkPageQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public ?EntityId $after = null,
    ) {
    }
}
