<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A host's availability windows (an audited read). */
final readonly class AvailabilityWindowsQuery implements Query
{
    public function __construct(
        public EntityId $host,
        public string $channel,
        public bool $finished,
        public ?EntityId $after,
    ) {
    }
}
