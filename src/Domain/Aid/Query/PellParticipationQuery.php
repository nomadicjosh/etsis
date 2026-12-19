<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;

/** The current Pell decision and its recent attributed changes, for administrators. */
final readonly class PellParticipationQuery implements Query
{
    public function __construct(public int $changes = 20)
    {
    }
}
