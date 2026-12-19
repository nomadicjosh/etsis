<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A section's course definition binding and choices. */
final readonly class SectionCourseBindingQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public ?string $cursor = null,
    ) {
    }
}
