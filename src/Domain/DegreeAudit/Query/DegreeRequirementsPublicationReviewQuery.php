<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews a requirements draft and seals a publication proof; nothing is recorded. */
final readonly class DegreeRequirementsPublicationReviewQuery implements Query
{
    public function __construct(
        public EntityId $id,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
