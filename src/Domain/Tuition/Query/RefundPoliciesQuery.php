<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of tuition refund policies after the given one. */
final readonly class RefundPoliciesQuery implements Query
{
    public function __construct(
        public ?EntityId $after = null,
    ) {
    }
}
