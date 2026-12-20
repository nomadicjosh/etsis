<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Stage or rejoin the signed-in owner's hosted fee checkout. */
final readonly class StartServiceFeeCheckoutCommand implements Command
{
    public function __construct(
        public EntityId $fee,
        public ?string $collection = null,
        public ?int $policyRevision = null,
    ) {
    }
}
