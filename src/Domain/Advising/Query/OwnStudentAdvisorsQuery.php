<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The signed-in student's own advisors. */
final readonly class OwnStudentAdvisorsQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
    ) {
    }
}
