<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The store receipt a confirmed requirements assignment returned; records nothing. */
final readonly class StudentRequirementsAssignmentQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
