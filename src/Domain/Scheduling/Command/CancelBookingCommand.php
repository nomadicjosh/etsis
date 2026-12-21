<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Cancel a booking. */
final readonly class CancelBookingCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public int $version,
    ) {
    }
}
