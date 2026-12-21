<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A saved booking policy change (an audited read). */
final readonly class BookingPolicyReceiptQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
