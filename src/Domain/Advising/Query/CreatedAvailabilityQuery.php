<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The result of an accepted availability window. */
final readonly class CreatedAvailabilityQuery implements Query
{
    public function __construct(
        public EntityId $host,
        public string $channel,
        public EntityId $id,
        public string $start,
        public string $end,
        public string $timezone,
        public int $minutes,
        #[\SensitiveParameter] public string $message,
    ) {
    }
}
