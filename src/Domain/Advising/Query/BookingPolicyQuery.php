<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;

/** The current appointment booking policy (an audited read). */
final readonly class BookingPolicyQuery implements Query
{
    public function __construct()
    {
    }
}
