<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One curriculum component of a program. */
final readonly class ProgramSpecializationQuery implements Query
{
    public function __construct(
        public EntityId $program,
        public EntityId $id,
    ) {
    }
}
