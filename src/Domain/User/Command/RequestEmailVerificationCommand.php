<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;

/** Send the signed-in owner a link to verify their sign-in email. */
final readonly class RequestEmailVerificationCommand implements Command
{
    public function __construct(
        public int $version,
    ) {
    }
}
