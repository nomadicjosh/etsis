<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of the student's own waitlist requests. */
final readonly class OwnWaitlistRequestsQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public ?EntityId $after = null,
    ) {
    }
}
