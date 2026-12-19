<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;

/** The person linked to the signed-in account, if any. */
final readonly class SignedInPersonQuery implements Query
{
}
