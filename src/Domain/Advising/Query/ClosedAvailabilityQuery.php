<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The result of an accepted availability closure. */
final readonly class ClosedAvailabilityQuery implements Query
{
    public function __construct(
        public EntityId $host,
        public string $channel,
        public EntityId $id,
        public int $version,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
