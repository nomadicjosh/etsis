<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A pursuit's current enrollment load for a term, through the staff, owner or advisor channel. */
final readonly class EnrollmentLoadQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public EntityId $term,
        public string $channel,
    ) {
    }
}
