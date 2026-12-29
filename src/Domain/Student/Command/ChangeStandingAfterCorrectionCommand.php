<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Change the reviewed period's standing after a correction review, as a new reasoned standing decision. */
final readonly class ChangeStandingAfterCorrectionCommand implements Command
{
    public function __construct(
        public EntityId $review,
        public int $version,
        public int $standingVersion,
        public EntityId $definition,
        #[\SensitiveParameter] public string $reason,
        public EntityId $operation,
    ) {
    }
}
