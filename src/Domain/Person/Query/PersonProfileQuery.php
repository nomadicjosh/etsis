<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A person's profile for the staff editor. */
final readonly class PersonProfileQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
