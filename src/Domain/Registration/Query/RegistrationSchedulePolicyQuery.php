<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;

/** The registration timetable, corequisite and faculty policies. */
final readonly class RegistrationSchedulePolicyQuery implements Query
{
    public function __construct()
    {
    }
}
