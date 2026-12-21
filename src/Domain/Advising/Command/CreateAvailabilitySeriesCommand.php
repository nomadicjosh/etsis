<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Offer a reviewed recurring availability series. */
final readonly class CreateAvailabilitySeriesCommand implements Command
{
    public function __construct(
        public EntityId $host,
        public string $channel,
        public EntityId $id,
        public array $pattern,
        public int $minutes,
        #[\SensitiveParameter] public string $message,
        public array $windows,
        public string $revision,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
