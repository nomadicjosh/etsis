<?php

declare(strict_types=1);

namespace Domain\Payments\Command;

use Codefy\CommandBus\Command;

/** Reopen the payer session's original pending checkout. */
final readonly class ResumePayerCheckoutCommand implements Command
{
    public function __construct(
        #[\SensitiveParameter] public string $cookie,
    ) {
    }
}
