<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record a reviewed reuse of selected earlier records. */
final readonly class CommitWorkReuseCommand implements Command
{
    public function __construct(
        public EntityId $student,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
