<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Read an activity decision receipt; an audited read. */
final readonly class StudentActivityReceiptQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $operation,
    ) {
    }
}
