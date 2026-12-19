<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The applicant summary shown beside casework. */
final readonly class AdmissionApplicantQuery implements Query
{
    public function __construct(
        public EntityId $application,
    ) {
    }
}
