<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Degree readiness suggestions; the request is audited, the draft is not changed. */
final readonly class DegreeReadinessAssistanceSuggestionQuery implements Query
{
    public function __construct(
        public EntityId $degree,
        public bool $consent,
        public string $revision,
    ) {
    }
}
