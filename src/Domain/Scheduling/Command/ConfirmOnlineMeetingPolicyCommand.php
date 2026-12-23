<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record a reviewed section meeting policy. */
final readonly class ConfirmOnlineMeetingPolicyCommand implements Command
{
    public function __construct(
        public EntityId $section,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['message' => self::class];
    }
}
