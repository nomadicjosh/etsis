<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One of the student's own waitlist requests. */
final readonly class OwnWaitlistRequestQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $entry,
    ) {
    }
}
