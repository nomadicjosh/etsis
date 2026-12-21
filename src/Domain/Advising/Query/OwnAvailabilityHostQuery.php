<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;

/** The signed-in advisor's person, as the host of their own availability. */
final readonly class OwnAvailabilityHostQuery implements Query
{
    public function __construct()
    {
    }
}
