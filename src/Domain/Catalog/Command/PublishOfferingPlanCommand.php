<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Publish a reviewed offering plan's sections. */
final readonly class PublishOfferingPlanCommand implements Command
{
    public function __construct(
        public EntityId $operation,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
