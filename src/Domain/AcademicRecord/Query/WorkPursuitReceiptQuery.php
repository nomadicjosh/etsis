<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The saved receipt of this reviewer's pursuit or reuse decision (an audited read). */
final readonly class WorkPursuitReceiptQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $operation,
        public ?EntityId $credit = null,
        public ?EntityId $receiving = null,
    ) {
    }
}
