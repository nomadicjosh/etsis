<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The sealed result of an accepted payment setup review, read without recording anything. */
final readonly class PaymentGatewaySetupResultQuery implements Query
{
    public function __construct(
        public EntityId $review,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
