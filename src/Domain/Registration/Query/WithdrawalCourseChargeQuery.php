<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The charge outcome of one withdrawal of an enrollment. */
final readonly class WithdrawalCourseChargeQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $enrollment,
        public int $sequence,
    ) {
    }
}
