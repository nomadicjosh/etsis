<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A section's instructional method, campus and reporting group. */
final readonly class SectionClassificationsQuery implements Query
{
    public function __construct(
        public EntityId $section,
    ) {
    }
}
