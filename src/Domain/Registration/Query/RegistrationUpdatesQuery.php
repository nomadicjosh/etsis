<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The signed-in owner's waitlist registration updates, newest first, twenty at a time. */
final readonly class RegistrationUpdatesQuery implements Query
{
    public function __construct(
        public bool $unreadOnly,
        public ?string $afterAt = null,
        public ?EntityId $after = null,
    ) {
    }
}
