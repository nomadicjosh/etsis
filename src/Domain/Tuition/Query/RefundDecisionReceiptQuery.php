<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The recorded receipt of a refund case decision. */
final readonly class RefundDecisionReceiptQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public EntityId $operation,
    ) {
    }
}
