<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The creation request this administrator confirmed from the review; records and queues nothing. */
final readonly class MoodleAccountRequestApprovalQuery implements Query
{
    public function __construct(
        public EntityId $person,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
