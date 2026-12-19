<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The saved reference for this actor's load policy publication. */
final readonly class EnrollmentLoadPolicyReceiptQuery implements Query
{
    public function __construct(
        public ?EntityId $program,
        public EntityId $operation,
    ) {
    }
}
