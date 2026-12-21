<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One published degree requirements version. */
final readonly class DegreeRequirementsVersionQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public EntityId $version,
    ) {
    }
}
