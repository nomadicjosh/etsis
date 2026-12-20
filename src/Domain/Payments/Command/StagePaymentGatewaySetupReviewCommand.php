<?php

declare(strict_types=1);

namespace Domain\Payments\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Validate a payment setup change and stage its sealed review under the caller's review id. */
final readonly class StagePaymentGatewaySetupReviewCommand implements Command
{
    public function __construct(
        public EntityId $review,
        public string $kind,
        #[\SensitiveParameter] public array $input,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
