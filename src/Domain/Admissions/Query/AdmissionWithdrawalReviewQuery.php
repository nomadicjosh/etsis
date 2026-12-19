<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Checks a withdrawal action and issues its sealed review; nothing is recorded until confirmation. */
final readonly class AdmissionWithdrawalReviewQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public string $action,
        public ?EntityId $request,
        #[\SensitiveParameter] public string $reason,
        public bool $mine,
    ) {
    }
}
