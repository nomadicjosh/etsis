<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A student's transfer credits for staff. */
final readonly class StudentTransferCreditsQuery implements Query
{
    public function __construct(
        public EntityId $student,
    ) {
    }
}
