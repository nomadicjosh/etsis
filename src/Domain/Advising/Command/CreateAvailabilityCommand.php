<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Offer one advising availability window. */
final readonly class CreateAvailabilityCommand implements Command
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
