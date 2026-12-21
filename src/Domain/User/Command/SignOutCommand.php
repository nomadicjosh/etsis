<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;
use Domain\User\ValueObject\VerifiedLoginCookie;

/** End the current sign-in: dispose of a pending institutional attempt, then revoke the session. */
final readonly class SignOutCommand implements Command
{
    public function __construct(
        #[\SensitiveParameter] public ?string $institutionalAttempt,
        #[\SensitiveParameter] public ?VerifiedLoginCookie $cookie,
    ) {
    }
}
