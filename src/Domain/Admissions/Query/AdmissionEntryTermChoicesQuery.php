<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Entry terms the application can be deferred or corrected to. */
final readonly class AdmissionEntryTermChoicesQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public string $search,
        public ?EntityId $after = null,
    ) {
    }
}
