<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A person's masked SSN for authorized staff. */
final readonly class PersonSsnQuery implements Query
{
    public function __construct(
        public EntityId $person,
    ) {
    }
}
