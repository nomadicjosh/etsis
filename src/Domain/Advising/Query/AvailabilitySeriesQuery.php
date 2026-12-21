<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One recurring availability offer with its windows (an audited read). */
final readonly class AvailabilitySeriesQuery implements Query
{
    public function __construct(
        public EntityId $host,
        public string $channel,
        public EntityId $series,
    ) {
    }
}
