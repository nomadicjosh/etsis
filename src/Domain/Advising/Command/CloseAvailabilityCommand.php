<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Close one advising availability window. */
final readonly class CloseAvailabilityCommand implements Command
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
