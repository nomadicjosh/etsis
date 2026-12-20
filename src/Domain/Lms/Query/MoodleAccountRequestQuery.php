<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A person's Moodle account request status. */
final readonly class MoodleAccountRequestQuery implements Query
{
    public function __construct(
        public EntityId $person,
    ) {
    }
}
