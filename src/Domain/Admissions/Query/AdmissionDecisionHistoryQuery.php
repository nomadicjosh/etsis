<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of an application's decision history. */
final readonly class AdmissionDecisionHistoryQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public ?string $cursor = null,
    ) {
    }
}
