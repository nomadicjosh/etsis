<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Checks an offer action and issues its sealed review; nothing is recorded until confirmation. */
final readonly class AdmissionOfferReviewQuery implements Query
{
    public function __construct(
        public EntityId $application,
        #[\SensitiveParameter] public array $input,
        public bool $mine,
    ) {
    }
}
