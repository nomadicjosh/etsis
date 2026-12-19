<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Staff ask a person to update one profile area; the caller supplies the request reference. */
final readonly class RequestProfileUpdateCommand implements Command
{
    public function __construct(
        public EntityId $person,
        public EntityId $requestId,
        public string $area,
        #[\SensitiveParameter] public string $message,
    ) {
    }
}
