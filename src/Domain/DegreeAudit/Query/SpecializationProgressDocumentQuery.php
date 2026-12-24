<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** An unofficial PDF of progress toward one assigned specialization for an authorized staff reader. */
final readonly class SpecializationProgressDocumentQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public EntityId $specialization,
    ) {
    }
}
