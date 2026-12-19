<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review matriculating an accepted application and issue its confirmation proof; nothing is recorded. */
final readonly class MatriculationReviewQuery implements Query
{
    public function __construct(
        public EntityId $application,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
