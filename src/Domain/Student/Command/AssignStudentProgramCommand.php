<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Confirm a reviewed program assignment. */
final readonly class AssignStudentProgramCommand implements Command
{
    public function __construct(
        public EntityId $student,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
