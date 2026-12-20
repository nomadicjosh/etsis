<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Ledger asset accounts that may receive gateway collections. */
final readonly class PaymentGatewayAssetsQuery implements Query
{
    public function __construct(
        public string $currency,
        public ?EntityId $after = null,
    ) {
    }
}
