<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews revoking a requirement exception and seals a proof; nothing is recorded. */
final readonly class RequirementRevokeReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public EntityId $adjustment,
        #[\SensitiveParameter] public string $reason,
        public ?EntityId $specialization = null,
    ) {
    }
}
