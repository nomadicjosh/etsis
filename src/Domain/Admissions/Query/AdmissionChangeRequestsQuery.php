<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The application's follow-up requests. */
final readonly class AdmissionChangeRequestsQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public bool $mine,
        public bool $finished,
        public ?EntityId $after,
        public bool $repliesOnly,
    ) {
    }
}
