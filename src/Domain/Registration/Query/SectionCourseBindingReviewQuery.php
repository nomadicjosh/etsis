<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review the course definition to bind; seals a proof and records nothing. */
final readonly class SectionCourseBindingReviewQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public EntityId $version,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
