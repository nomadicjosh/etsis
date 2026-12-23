<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Publish a reviewed public event. */
final readonly class PublishPublicEventCommand implements Command
{
    public function __construct(
        public EntityId $booking,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
