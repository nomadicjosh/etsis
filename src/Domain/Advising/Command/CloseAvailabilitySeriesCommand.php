<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Close a recurring offer's reviewed remaining windows. */
final readonly class CloseAvailabilitySeriesCommand implements Command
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
