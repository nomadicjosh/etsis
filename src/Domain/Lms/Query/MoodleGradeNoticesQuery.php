<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The signed-in staff member's own grade intake notices. */
final readonly class MoodleGradeNoticesQuery implements Query
{
    public function __construct(
        public bool $unread,
        public ?EntityId $after = null,
    ) {
    }
}
