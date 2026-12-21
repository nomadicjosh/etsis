<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The receipt of a recorded requirements publication, read back by its review. */
final readonly class PublishedDegreeRequirementsQuery implements Query
{
    public function __construct(
        public EntityId $id,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
