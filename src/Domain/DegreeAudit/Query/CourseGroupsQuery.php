<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of course groups. */
final readonly class CourseGroupsQuery implements Query
{
    public function __construct(
        public string $search = "",
        public ?EntityId $after = null,
        public bool $publishedOnly = false,
    ) {
    }
}
