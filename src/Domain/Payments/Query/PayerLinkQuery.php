<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The owner's current payer link for one term account. */
final readonly class PayerLinkQuery implements Query
{
    public function __construct(
        public EntityId $account,
    ) {
    }
}
