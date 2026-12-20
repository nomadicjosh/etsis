<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Confirm a reviewed student activity decision. */
final readonly class DecideStudentActivityCommand implements Command
{
    public function __construct(
        public EntityId $student,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
