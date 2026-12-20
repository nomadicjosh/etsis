<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A receiving decision recovered by the registrar who recorded it. */
final readonly class InternalTransferDecisionQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public EntityId $award,
        public EntityId $operation,
    ) {
    }
}
