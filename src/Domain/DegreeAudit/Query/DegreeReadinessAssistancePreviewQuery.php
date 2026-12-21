<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** What degree readiness assistance would send, before consent. */
final readonly class DegreeReadinessAssistancePreviewQuery implements Query
{
    public function __construct(
        public EntityId $degree,
    ) {
    }
}
