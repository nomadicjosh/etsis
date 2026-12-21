<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews a requirement exception grant and seals a proof; nothing is recorded. */
final readonly class RequirementGrantReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public array $definition,
        #[\SensitiveParameter] public string $reason,
        public ?EntityId $specialization = null,
    ) {
    }
}
