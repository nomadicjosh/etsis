<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Assistance\ValueObject\AuthoringTask;
use Domain\Shared\ValueObject\EntityId;

/** Suggested program text for a consented, unchanged draft; nothing is saved. */
final readonly class ProgramAssistanceSuggestionQuery implements Query
{
    public function __construct(
        public EntityId $program,
        public AuthoringTask $task,
        public bool $consent,
        public string $revision,
    ) {
    }
}
