<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** An application's matriculation history. */
final readonly class MatriculationHistoryQuery implements Query
{
    public function __construct(
        public EntityId $application,
    ) {
    }
}
