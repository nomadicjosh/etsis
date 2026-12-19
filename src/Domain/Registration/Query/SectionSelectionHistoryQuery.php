<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A section's offering selection history. */
final readonly class SectionSelectionHistoryQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public ?string $cursor = null,
    ) {
    }
}
