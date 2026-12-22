<?php

declare(strict_types=1);

namespace Domain\Audit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Audit entries about one subject, as the audit screen shows them. */
final readonly class SubjectAuditEventsQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
