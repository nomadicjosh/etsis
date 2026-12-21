<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One degree requirements working draft. */
final readonly class DegreeRequirementsDraftQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
