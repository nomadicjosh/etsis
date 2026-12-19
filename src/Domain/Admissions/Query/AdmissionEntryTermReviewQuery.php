<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Checks an entry-term approval and issues its sealed review; nothing is recorded until confirmation. */
final readonly class AdmissionEntryTermReviewQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public EntityId $target,
        public string $kind,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
