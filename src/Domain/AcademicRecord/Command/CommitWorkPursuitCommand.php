<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record a reviewed pursuit decision for one academic record. */
final readonly class CommitWorkPursuitCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $credit,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
