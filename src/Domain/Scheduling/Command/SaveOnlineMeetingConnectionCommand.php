<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Save an online meeting connection and its credentials. */
final readonly class SaveOnlineMeetingConnectionCommand implements Command
{
    public function __construct(
        public ?EntityId $id,
        public int $version,
        public EntityId $operation,
        public string $provider,
        public string $label,
        public bool $enabled,
        public int $joinBefore,
        #[\SensitiveParameter] public array $credentials,
        public string $reason,
    ) {
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['message' => self::class];
    }
}
