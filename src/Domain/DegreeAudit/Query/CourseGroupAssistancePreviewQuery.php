<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** What would be sent to the assistance provider for a saved course group. */
final readonly class CourseGroupAssistancePreviewQuery implements Query
{
    public function __construct(
        public EntityId $group,
    ) {
    }
}
