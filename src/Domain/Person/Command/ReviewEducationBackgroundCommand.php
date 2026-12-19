<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record an admissions review outcome for one institution attended. */
final readonly class ReviewEducationBackgroundCommand implements Command
{
    public function __construct(
        public EntityId $person,
        public string $entryKey,
        public string $status,
        public int $version,
        #[\SensitiveParameter] public string $feedback,
    ) {
    }
}
