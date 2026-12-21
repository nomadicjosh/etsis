<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;

/** Whether the signed-in advisor manages their own availability. */
final readonly class AvailabilityManagementQuery implements Query
{
    public function __construct()
    {
    }
}
