<?php

declare(strict_types=1);

namespace Domain\Lms\Command;

use Codefy\CommandBus\Command;
use Domain\Lms\ValueObject\MoodleExternalId;
use Domain\Shared\ValueObject\EntityId;

/** Link a published section to an independently verified Moodle course. */
final readonly class LinkMoodleSectionCommand implements Command
{
    public function __construct(
        public EntityId $section,
        public MoodleExternalId $course,
        #[\SensitiveParameter] public string $reason,
        public bool $acknowledged,
    ) {
    }
}
