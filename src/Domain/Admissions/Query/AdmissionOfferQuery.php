<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The application's current admission offer, for the applicant or staff. */
final readonly class AdmissionOfferQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public bool $mine,
    ) {
    }
}
