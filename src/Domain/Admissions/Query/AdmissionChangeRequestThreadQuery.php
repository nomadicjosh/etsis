<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One follow-up request and its messages. */
final readonly class AdmissionChangeRequestThreadQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public EntityId $request,
        public bool $mine,
    ) {
    }
}
