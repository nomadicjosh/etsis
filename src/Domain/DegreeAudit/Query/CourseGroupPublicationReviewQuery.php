<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seals a course group publication review; it records nothing. */
final readonly class CourseGroupPublicationReviewQuery implements Query
{
    public function __construct(
        public EntityId $id,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
