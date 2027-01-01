<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Terms the signed-in student can choose for an enrollment verification letter. */
final readonly class EnrollmentVerificationTermsQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public string $search = '',
        public ?EntityId $after = null,
    ) {
    }
}
