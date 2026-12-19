<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review moving an application to another program and issue its confirmation proof; nothing is recorded. */
final readonly class AdmissionProgramCorrectionReviewQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public EntityId $targetProgram,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
