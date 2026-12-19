<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Course group suggestions for a consented, unchanged draft; nothing is saved. */
final readonly class CourseGroupAssistanceSuggestionQuery implements Query
{
    public function __construct(
        public EntityId $group,
        public bool $consent,
        public string $revision,
    ) {
    }
}
