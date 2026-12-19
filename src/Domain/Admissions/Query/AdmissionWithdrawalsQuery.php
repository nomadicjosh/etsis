<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The application's withdrawal requests. */
final readonly class AdmissionWithdrawalsQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public bool $mine,
        public ?EntityId $after = null,
    ) {
    }
}
