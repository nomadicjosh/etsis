<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The result of an accepted recurring availability closure. */
final readonly class ClosedAvailabilitySeriesQuery implements Query
{
    public function __construct(
        public EntityId $host,
        public string $channel,
        public EntityId $id,
        public int $version,
        public array $windows,
        #[\SensitiveParameter] public string $reason,
        public string $revision,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
