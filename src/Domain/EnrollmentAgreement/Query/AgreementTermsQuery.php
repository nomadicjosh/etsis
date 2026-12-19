<?php

declare(strict_types=1);

namespace Domain\EnrollmentAgreement\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Terms that agreements can be assigned for. */
final readonly class AgreementTermsQuery implements Query
{
    public function __construct(
        public ?EntityId $after = null,
    ) {
    }
}
