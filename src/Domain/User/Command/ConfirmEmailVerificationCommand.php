<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;

/** Confirm the signed-in owner's sign-in email with the emailed link. */
final readonly class ConfirmEmailVerificationCommand implements Command
{
    public function __construct(
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
