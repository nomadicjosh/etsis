<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;

/** A signed gateway notification wakes reconciliation of the named checkout; it never posts money itself. */
final readonly class ReceivePaymentWebhookCommand implements Command
{
    public function __construct(
        #[\SensitiveParameter] public string $raw,
        #[\SensitiveParameter] public string $signature,
    ) {
    }
}
