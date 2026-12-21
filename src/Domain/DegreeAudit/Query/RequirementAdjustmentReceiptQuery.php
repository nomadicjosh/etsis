<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The audited receipt of one requirement exception decision. */
final readonly class RequirementAdjustmentReceiptQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public EntityId $operation,
        public ?EntityId $specialization = null,
    ) {
    }
}
