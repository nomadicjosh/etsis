<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The receipt of a removed-attempt correction confirmed under this review. */
final readonly class RemovedAttemptCorrectionConfirmationQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        public EntityId $operation,
        public int $version,
        public int $milli,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $proof,
    ) {
    }
}
