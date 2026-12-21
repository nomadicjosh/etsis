<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The audited receipt of a recorded grade-change decision. */
final readonly class GradeChangeResolutionReceiptQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public EntityId $reference,
    ) {
    }
}
