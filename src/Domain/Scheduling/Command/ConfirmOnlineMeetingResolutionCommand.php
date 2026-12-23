<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record a reviewed meeting reconciliation. */
final readonly class ConfirmOnlineMeetingResolutionCommand implements Command
{
    public function __construct(
        public EntityId $occurrence,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['message' => self::class];
    }
}
