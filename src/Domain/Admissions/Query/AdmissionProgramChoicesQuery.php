<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Programs an application may be corrected to. */
final readonly class AdmissionProgramChoicesQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public string $search,
        public ?EntityId $after = null,
    ) {
    }
}
