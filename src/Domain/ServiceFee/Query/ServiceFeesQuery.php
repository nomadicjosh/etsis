<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of a person's fees for staff. */
final readonly class ServiceFeesQuery implements Query
{
    public function __construct(
        public EntityId $person,
        public ?EntityId $after = null,
        public ?EntityId $fee = null,
    ) {
    }
}
