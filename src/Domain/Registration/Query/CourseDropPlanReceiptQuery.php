<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The recorded drop plan; staff reads for a named student must be their own confirmation. */
final readonly class CourseDropPlanReceiptQuery implements Query
{
    public function __construct(
        public EntityId $operation,
        public bool $byStaff,
        public ?EntityId $student = null,
    ) {
    }
}
