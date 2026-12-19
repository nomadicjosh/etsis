<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The minimized course input staff inspect before consenting to assistance; no provider call. */
final readonly class CourseAssistancePreviewQuery implements Query
{
    public function __construct(
        public EntityId $course,
    ) {
    }
}
