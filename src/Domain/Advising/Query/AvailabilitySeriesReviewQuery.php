<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review a recurring availability offer and issue its proof. */
final readonly class AvailabilitySeriesReviewQuery implements Query
{
    public function __construct(
        public EntityId $host,
        public string $channel,
        public array $pattern,
        public int $minutes,
        #[\SensitiveParameter] public string $message,
    ) {
    }
}
