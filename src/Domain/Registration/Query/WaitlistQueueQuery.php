<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of a section's waitlist queue, for staff. */
final readonly class WaitlistQueueQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public int $after = 0,
    ) {
    }
}
