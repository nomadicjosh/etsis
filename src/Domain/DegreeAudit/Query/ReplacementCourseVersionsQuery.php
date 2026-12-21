<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Published versions of a replacement course. */
final readonly class ReplacementCourseVersionsQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public EntityId $course,
        public ?string $cursor = null,
        public ?EntityId $specialization = null,
    ) {
    }
}
