<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The staff member’s own confirmed registration batch or plan receipt. */
final readonly class RegistrationBatchReceiptQuery implements Query
{
    public function __construct(
        public EntityId $operation,
    ) {
    }
}
