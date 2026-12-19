<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The application's approved entry term. */
final readonly class AdmissionEntryTermQuery implements Query
{
    public function __construct(
        public EntityId $application,
    ) {
    }
}
