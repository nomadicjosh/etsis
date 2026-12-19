<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A reporting group's place in the reporting hierarchy. */
final readonly class ReportingHierarchyQuery implements Query
{
    public function __construct(
        public EntityId $group,
    ) {
    }
}
