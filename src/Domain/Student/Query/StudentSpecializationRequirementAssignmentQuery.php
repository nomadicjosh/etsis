<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The receipt a committed specialization requirements assignment returned; records nothing. */
final readonly class StudentSpecializationRequirementAssignmentQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public EntityId $specialization,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
