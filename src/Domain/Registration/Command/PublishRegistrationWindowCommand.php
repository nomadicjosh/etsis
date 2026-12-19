<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Publish a reviewed registration window for a term. */
final readonly class PublishRegistrationWindowCommand implements Command
{
    public function __construct(
        public EntityId $term,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
