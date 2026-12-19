<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A section's current waitlist policy, for staff who set it. */
final readonly class WaitlistPolicyQuery implements Query
{
    public function __construct(
        public EntityId $section,
    ) {
    }
}
