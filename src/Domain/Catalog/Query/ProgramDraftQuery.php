<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The working draft of an academic program, with its revision hash. */
final readonly class ProgramDraftQuery implements Query
{
    public function __construct(
        public EntityId $program,
    ) {
    }
}
