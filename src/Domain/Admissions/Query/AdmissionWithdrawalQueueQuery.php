<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Pending withdrawal requests awaiting staff. */
final readonly class AdmissionWithdrawalQueueQuery implements Query
{
    public function __construct(
        public ?EntityId $after = null,
    ) {
    }
}
