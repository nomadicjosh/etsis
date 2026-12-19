<?php

declare(strict_types=1);

namespace Domain\EnrollmentAgreement\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The signed-in student's agreements. */
final readonly class OwnerAgreementHomeQuery implements Query
{
    public function __construct(
        public ?EntityId $after = null,
    ) {
    }
}
