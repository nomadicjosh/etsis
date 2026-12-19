<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Publishes a reviewed program definition as a historical fact. */
final readonly class PublishProgramCommand implements Command
{
    public function __construct(
        public EntityId $program,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
