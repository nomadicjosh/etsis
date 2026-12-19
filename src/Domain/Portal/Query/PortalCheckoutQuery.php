<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The hosted checkout page for the owner's attempt: the named payment, or the account's active attempt. */
final readonly class PortalCheckoutQuery implements Query
{
    public function __construct(
        public EntityId $account,
        public ?EntityId $payment = null,
    ) {
    }
}
