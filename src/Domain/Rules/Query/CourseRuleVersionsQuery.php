<?php

declare(strict_types=1);

namespace Domain\Rules\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of a course rule's revisions. */
final readonly class CourseRuleVersionsQuery implements Query
{
    public function __construct(
        public EntityId $rule,
        public ?int $before = null,
    ) {
    }
}
