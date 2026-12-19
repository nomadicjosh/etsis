<?php

declare(strict_types=1);

namespace Domain\EnrollmentAgreement\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One agreement, for staff or its student. */
final readonly class AgreementQuery implements Query
{
    public function __construct(
        public EntityId $agreement,
        public string $mode = 'staff',
    ) {
    }
}
