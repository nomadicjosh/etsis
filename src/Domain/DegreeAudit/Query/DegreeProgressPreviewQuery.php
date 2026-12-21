<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Current degree progress for a pursuit. */
final readonly class DegreeProgressPreviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
    ) {
    }
}
