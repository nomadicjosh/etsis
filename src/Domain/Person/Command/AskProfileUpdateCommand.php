<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** The owner asks the office to review a profile fact they cannot correct themselves. */
final readonly class AskProfileUpdateCommand implements Command
{
    public function __construct(
        public ?EntityId $person,
        public EntityId $requestId,
        public string $area,
        #[\SensitiveParameter] public string $message,
        #[\SensitiveParameter] public ?string $requestedEmail = null,
    ) {
    }
}
