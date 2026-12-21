<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Advisors whose availability staff may manage. */
final readonly class AvailabilityHostCandidatesQuery implements Query
{
    public function __construct(
        public string $search,
        public ?EntityId $after,
    ) {
    }
}
