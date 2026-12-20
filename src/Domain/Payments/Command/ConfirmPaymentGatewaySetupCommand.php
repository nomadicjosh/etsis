<?php

declare(strict_types=1);

namespace Domain\Payments\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Accept a reviewed payment setup change. */
final readonly class ConfirmPaymentGatewaySetupCommand implements Command
{
    public function __construct(
        public EntityId $review,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
