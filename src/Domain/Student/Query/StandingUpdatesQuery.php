<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The signed-in owner's academic standing notifications, newest first, twenty at a time. */
final readonly class StandingUpdatesQuery implements Query
{
    public function __construct(
        public bool $unreadOnly,
        public ?string $afterAt = null,
        public ?EntityId $after = null,
    ) {
    }
}
