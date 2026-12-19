<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Commit a reviewed answer change. */
final readonly class CommitApplicationAnswersCommand implements Command
{
    public function __construct(
        public EntityId $application,
        #[\SensitiveParameter] public string $token,
        public bool $mine,
    ) {
    }
}
