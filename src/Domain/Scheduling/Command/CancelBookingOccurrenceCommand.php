<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Cancel one meeting of a booking. */
final readonly class CancelBookingOccurrenceCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public EntityId $occurrence,
        public int $version,
    ) {
    }
}
