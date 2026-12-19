<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Graduate-course approvals for a student and section, optionally in one pursuit. */
final readonly class GraduateCourseApprovalQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public ?EntityId $pursuit = null,
    ) {
    }
}
