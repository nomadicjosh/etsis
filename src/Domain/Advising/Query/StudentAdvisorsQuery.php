<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A student pursuit's advisor assignments. */
final readonly class StudentAdvisorsQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
    ) {
    }
}
