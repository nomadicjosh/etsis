<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Whether the signed-in owner can pay online and, for one of their accounts, how. */
final readonly class PortalPaymentStatusQuery implements Query
{
    public function __construct(
        public ?EntityId $account = null,
    ) {
    }
}
