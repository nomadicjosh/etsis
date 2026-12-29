<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A section's primary and additional instructors, with the revision to change them against. */
final readonly class SectionInstructorsQuery implements Query
{
    public function __construct(
        public EntityId $section,
    ) {
    }
}
