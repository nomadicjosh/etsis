<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One program published to the public catalog. */
final readonly class ProgramListingQuery implements Query
{
    public function __construct(
        public EntityId $program,
    ) {
    }
}
