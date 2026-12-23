<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;

/** Confirm the signed-in user may manage connections; returns nothing. */
final readonly class OnlineMeetingConnectionAccessQuery implements Query
{
}
