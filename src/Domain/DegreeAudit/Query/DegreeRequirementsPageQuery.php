<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of a program's degree requirements drafts. */
final readonly class DegreeRequirementsPageQuery implements Query
{
    public function __construct(
        public EntityId $program,
        public ?EntityId $after = null,
        public ?EntityId $specialization = null,
    ) {
    }
}
