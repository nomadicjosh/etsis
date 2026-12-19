<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A program's website catalog setting for staff. */
final readonly class ProgramListingStateQuery implements Query
{
    public function __construct(
        public EntityId $program,
    ) {
    }
}
