<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The caller's saved graduate-course decision under an operation, if any. */
final readonly class GraduateCourseApprovalReceiptQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $pursuit,
        public EntityId $operation,
    ) {
    }
}
