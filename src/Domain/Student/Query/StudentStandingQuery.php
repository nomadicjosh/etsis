<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/**
 * Read a pursuit's current standing periods for staff.
 */
final readonly class StudentStandingQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
    ) {
    }
}
