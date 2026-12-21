<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;

/** Set the account password with a one-time setup link. */
final readonly class CompleteAccountSetupCommand implements Command
{
    public function __construct(
        #[\SensitiveParameter] public string $token,
        #[\SensitiveParameter] public string $password,
    ) {
    }
}
