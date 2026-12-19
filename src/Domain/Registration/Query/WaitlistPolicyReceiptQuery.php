<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The caller's saved waitlist policy decision under an operation. */
final readonly class WaitlistPolicyReceiptQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public EntityId $operation,
    ) {
    }
}
