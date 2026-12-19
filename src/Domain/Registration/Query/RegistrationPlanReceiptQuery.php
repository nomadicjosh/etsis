<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The actor’s own confirmed schedule plan receipt for one student. */
final readonly class RegistrationPlanReceiptQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $operation,
        public bool $byStaff,
    ) {
    }
}
