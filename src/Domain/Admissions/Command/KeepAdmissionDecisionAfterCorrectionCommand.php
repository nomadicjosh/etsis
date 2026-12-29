<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Admissions keeps a recorded decision, with a reason, after answers were corrected following it. */
final readonly class KeepAdmissionDecisionAfterCorrectionCommand implements Command
{
    public function __construct(
        public EntityId $application,
        public EntityId $review,
        public int $version,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
