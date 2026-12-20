<?php

declare(strict_types=1);

namespace Domain\Lms\Command;

use Codefy\CommandBus\Command;
use Domain\Lms\ValueObject\MoodleExternalId;
use Domain\Shared\ValueObject\EntityId;

/** Link a category source to an independently verified Moodle category. */
final readonly class LinkMoodleCategoryCommand implements Command
{
    public function __construct(
        public EntityId $reference,
        public MoodleExternalId $category,
        public bool $acknowledged,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
