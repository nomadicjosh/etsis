<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Checkout attempts for an account or fee, for its owner or staff. */
final readonly class PaymentActivityQuery implements Query
{
    public function __construct(
        public string $kind,
        public EntityId $target,
        public string $mode,
        public ?EntityId $after = null,
    ) {
    }
}
