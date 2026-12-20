<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Read a recorded primary-program selection by its operation. */
final readonly class StudentPrimaryProgramReceiptQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $operation,
    ) {
    }
}
