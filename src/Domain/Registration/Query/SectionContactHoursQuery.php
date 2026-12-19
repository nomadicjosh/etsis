<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A section's contact hours draft and policy. */
final readonly class SectionContactHoursQuery implements Query
{
    public function __construct(
        public EntityId $section,
    ) {
    }
}
