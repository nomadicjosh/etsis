<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;

/** The signed-in owner's person for notification preferences. */
final readonly class NotificationPreferencesOwnerQuery implements Query
{
}
