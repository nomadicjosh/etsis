<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Requirement versions that may be assigned to a program assignment. */
final readonly class StudentRequirementChoicesQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public ?string $cursor = null,
    ) {
    }
}
