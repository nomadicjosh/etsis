<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Whether and how a section may be audited. */
final readonly class CourseAuditingPolicyQuery implements Query
{
    public function __construct(
        public EntityId $section,
    ) {
    }
}
