<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A staff member's saved waitlist removal under an operation. */
final readonly class WaitlistRemovalReceiptQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public EntityId $operation,
    ) {
    }
}
