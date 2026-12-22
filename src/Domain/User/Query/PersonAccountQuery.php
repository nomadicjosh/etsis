<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A person's linked sign-in account for authorized staff; never its credentials. */
final readonly class PersonAccountQuery implements Query
{
    public function __construct(
        public EntityId $person,
    ) {
    }
}
