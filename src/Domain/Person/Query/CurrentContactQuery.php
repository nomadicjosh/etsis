<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The current contact details of the expected profile owner. */
final readonly class CurrentContactQuery implements Query
{
    public function __construct(
        public EntityId $person,
    ) {
    }
}
