<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Publishes a reviewed website menu. */
final readonly class PublishWebsiteMenuCommand implements Command
{
    public function __construct(
        public string $slot,
        public EntityId $operation,
        public string $revision,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
