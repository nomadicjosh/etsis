<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of the signed-in staff member's import jobs. */
final readonly class ImportJobsQuery implements Query
{
    public function __construct(
        public ?EntityId $after = null,
    ) {
    }
}
