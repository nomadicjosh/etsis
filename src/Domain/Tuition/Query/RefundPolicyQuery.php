<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One tuition refund policy with its current version. */
final readonly class RefundPolicyQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
