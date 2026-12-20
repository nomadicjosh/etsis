<?php

declare(strict_types=1);

namespace Domain\Payments\Command;

use Codefy\CommandBus\Command;

/** Queue a reviewed receipt resend. */
final readonly class ResendPaymentReceiptCommand implements Command
{
    public function __construct(
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
