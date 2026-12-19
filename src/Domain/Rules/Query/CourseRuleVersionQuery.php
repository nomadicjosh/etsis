<?php

declare(strict_types=1);

namespace Domain\Rules\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One recorded course-rule revision. */
final readonly class CourseRuleVersionQuery implements Query
{
    public function __construct(
        public EntityId $version,
    ) {
    }
}
