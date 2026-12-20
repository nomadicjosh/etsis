<?php

declare(strict_types=1);

namespace Domain\Payments\Command;

use Codefy\CommandBus\Command;

/** Record a reviewed payer link replacement or revocation. */
final readonly class ConfirmPayerLinkCommand implements Command
{
    public function __construct(
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
