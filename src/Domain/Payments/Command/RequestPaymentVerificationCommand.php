<?php

declare(strict_types=1);

namespace Domain\Payments\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Queue server verification of one checkout attempt for its owner or staff. */
final readonly class RequestPaymentVerificationCommand implements Command
{
    public function __construct(
        public EntityId $payment,
        public string $mode,
    ) {
    }
}
