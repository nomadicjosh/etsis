<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One of the signed-in staff member's import jobs. */
final readonly class ImportJobStatusQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
