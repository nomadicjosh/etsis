<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Requirements with active exceptions applied. */
final readonly class RequirementAdjustmentPreviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public ?EntityId $specialization = null,
    ) {
    }
}
