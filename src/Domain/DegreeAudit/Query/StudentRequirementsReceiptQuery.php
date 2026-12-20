<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** An audited receipt of a recorded requirements assignment. */
final readonly class StudentRequirementsReceiptQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public EntityId $operation,
    ) {
    }
}
