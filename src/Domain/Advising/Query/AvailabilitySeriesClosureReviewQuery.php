<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review closing the remaining windows of a recurring offer. */
final readonly class AvailabilitySeriesClosureReviewQuery implements Query
{
    public function __construct(
        public EntityId $host,
        public string $channel,
        public EntityId $series,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
