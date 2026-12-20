<?php

declare(strict_types=1);

namespace Domain\Payments\Command;

use Codefy\CommandBus\Command;

/** Queue server verification of the payer session's checkout. */
final readonly class RequestPayerVerificationCommand implements Command
{
    public function __construct(
        #[\SensitiveParameter] public string $cookie,
    ) {
    }
}
