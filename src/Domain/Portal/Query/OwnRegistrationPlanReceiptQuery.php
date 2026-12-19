<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The signed-in student's own schedule receipt. */
final readonly class OwnRegistrationPlanReceiptQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $operation,
    ) {
    }
}
