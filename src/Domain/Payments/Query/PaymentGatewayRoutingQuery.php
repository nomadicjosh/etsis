<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;

/** The route that collects one purpose in one currency. */
final readonly class PaymentGatewayRoutingQuery implements Query
{
    public function __construct(
        public string $purpose,
        public string $currency,
    ) {
    }
}
