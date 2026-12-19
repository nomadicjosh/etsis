<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Sections whose enrollment is below, at or above the planned range. */
final readonly class SectionEnrollmentReviewQuery implements Query
{
    public function __construct(
        public string $state,
        public string $search,
        public bool $includeInactive,
        public ?EntityId $term = null,
        public ?EntityId $after = null,
    ) {
    }
}
