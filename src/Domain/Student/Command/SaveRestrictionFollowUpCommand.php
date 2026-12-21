<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use DateTimeImmutable;
use Domain\Shared\ValueObject\EntityId;

/** Assigns or clears a hold’s follow-up at the reviewed work revision. */
final readonly class SaveRestrictionFollowUpCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public EntityId $office,
        public int $workRevision,
        public ?EntityId $assignee,
        public ?DateTimeImmutable $followUpOn,
    ) {
    }
}
