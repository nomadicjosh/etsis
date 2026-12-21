<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Published versions of degree requirements. */
final readonly class DegreeRequirementsVersionsQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public ?string $cursor = null,
    ) {
    }
}
