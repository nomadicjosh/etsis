<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of the signed-in owner's fees; the named person must be the owner. */
final readonly class OwnServiceFeesQuery implements Query
{
    public function __construct(
        public EntityId $person,
        public string $purpose,
        public ?EntityId $after = null,
        public ?EntityId $fee = null,
    ) {
    }
}
