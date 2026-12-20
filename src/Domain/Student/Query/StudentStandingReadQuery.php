<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/**
 * Audited read of standing for the student or their advisor.
 */
final readonly class StudentStandingReadQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public bool $advisor,
    ) {
    }
}
