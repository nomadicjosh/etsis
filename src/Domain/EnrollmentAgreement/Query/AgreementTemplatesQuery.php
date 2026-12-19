<?php

declare(strict_types=1);

namespace Domain\EnrollmentAgreement\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of agreement templates for staff. */
final readonly class AgreementTemplatesQuery implements Query
{
    public function __construct(
        public ?EntityId $after = null,
    ) {
    }
}
