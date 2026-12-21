<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Queue a new account setup link for a staff-created person. */
final readonly class ReissueAccountSetupCommand implements Command
{
    public function __construct(
        public EntityId $person,
    ) {
    }
}
