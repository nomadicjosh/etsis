<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The receipt of a recorded requirement exception, read back by its review without recording. */
final readonly class CommittedRequirementAdjustmentQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        #[\SensitiveParameter] public string $token,
        public ?EntityId $specialization = null,
    ) {
    }
}
