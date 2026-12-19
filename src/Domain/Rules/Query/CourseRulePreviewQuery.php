<?php

declare(strict_types=1);

namespace Domain\Rules\Query;

use Codefy\QueryBus\Query;

/** How a course-rule tree evaluates against chosen course publications. */
final readonly class CourseRulePreviewQuery implements Query
{
    public function __construct(
        public array $tree,
        public array $publications,
    ) {
    }
}
