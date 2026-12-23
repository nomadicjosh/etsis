<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record a reviewed host link change. */
final readonly class ConfirmOnlineMeetingHostCommand implements Command
{
    public function __construct(
        public EntityId $person,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['message' => self::class];
    }
}
