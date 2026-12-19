<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Assistance\ValueObject\AuthoringTask;
use Domain\Shared\ValueObject\EntityId;

/** Advisory text for one consented authoring task; the course itself is not changed. */
final readonly class CourseAssistanceSuggestionQuery implements Query
{
    public function __construct(
        public EntityId $course,
        public AuthoringTask $task,
        public bool $consent,
        public string $revision,
    ) {
    }
}
