<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review withdrawing or resuming an application and issue its confirmation proof; nothing is recorded. */
final readonly class AdmissionReviewStateReviewQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public bool $withdraw,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
