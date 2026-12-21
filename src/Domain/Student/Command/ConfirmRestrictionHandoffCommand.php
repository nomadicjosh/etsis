<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Confirms a reviewed hold handoff. */
final readonly class ConfirmRestrictionHandoffCommand implements Command
{
    public function __construct(
        public EntityId $id,
        #[\SensitiveParameter] public string $reviewToken,
        public bool $acknowledgeAccess,
    ) {
    }
}
