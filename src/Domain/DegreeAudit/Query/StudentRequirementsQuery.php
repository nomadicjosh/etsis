<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A student program assignment's assigned requirements. */
final readonly class StudentRequirementsQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
    ) {
    }
}
