<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record the reviewed decision correction. */
final readonly class CorrectAdmissionDecisionCommand implements Command
{
    public function __construct(
        public EntityId $application,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
