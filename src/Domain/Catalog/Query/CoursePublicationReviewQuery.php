<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seal the working course definition for publication review; nothing is recorded. */
final readonly class CoursePublicationReviewQuery implements Query
{
    public function __construct(
        public EntityId $course,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
