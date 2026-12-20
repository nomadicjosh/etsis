<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of payment connections, routes or assets for setup staff. */
final readonly class PaymentGatewayDirectoryQuery implements Query
{
    public function __construct(
        public string $kind,
        public ?EntityId $after = null,
    ) {
    }
}
