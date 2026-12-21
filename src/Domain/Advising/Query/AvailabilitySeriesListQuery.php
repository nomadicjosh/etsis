<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A host's recurring availability offers (an audited read). */
final readonly class AvailabilitySeriesListQuery implements Query
{
    public function __construct(
        public EntityId $host,
        public string $channel,
        public ?EntityId $after,
    ) {
    }
}
