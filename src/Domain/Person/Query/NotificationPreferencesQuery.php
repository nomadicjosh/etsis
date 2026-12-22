<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A person's notification display preferences. */
final readonly class NotificationPreferencesQuery implements Query
{
    public function __construct(
        public EntityId $person,
        public bool $ownerOnly,
    ) {
    }
}
