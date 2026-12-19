<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Register a reviewed later waitlist request ahead of the queue under its review operation. */
final readonly class BypassWaitlistCommand implements Command
{
    public function __construct(
        public EntityId $section,
        public EntityId $student,
        public EntityId $person,
        public EntityId $entry,
        public EntityId $operation,
        public int $version,
        public string $assessmentRevision,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
