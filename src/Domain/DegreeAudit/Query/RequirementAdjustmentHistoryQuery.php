<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of requirement exception history. */
final readonly class RequirementAdjustmentHistoryQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public ?string $cursor = null,
        public ?EntityId $specialization = null,
    ) {
    }
}
