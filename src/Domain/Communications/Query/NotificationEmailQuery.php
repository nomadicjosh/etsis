<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A person's notification email consent and pending work. */
final readonly class NotificationEmailQuery implements Query
{
    public function __construct(
        public EntityId $person,
        public ?EntityId $after = null,
    ) {
    }
}
