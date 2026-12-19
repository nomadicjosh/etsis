<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The documents on an application, for staff or for the applicant. */
final readonly class AdmissionDocumentsQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public bool $staff,
    ) {
    }
}
