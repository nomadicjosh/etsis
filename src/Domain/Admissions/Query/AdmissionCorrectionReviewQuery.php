<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review correcting a recorded decision and issue its confirmation proof; nothing is recorded. */
final readonly class AdmissionCorrectionReviewQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public bool $accept,
        #[\SensitiveParameter] public string $reason,
        public array $documents = [],
    ) {
    }
}
