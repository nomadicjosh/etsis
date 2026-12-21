<?php

declare(strict_types=1);

namespace Domain\Transcript\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Assigns, reassigns or clears the colleague handling a transcript request. */
final readonly class AssignTranscriptWorkCommand implements Command
{
    public function __construct(
        public EntityId $request,
        public int $version,
        public int $requestVersion,
        public ?EntityId $assignee,
        public ?EntityId $assigneePerson,
    ) {
    }
}
