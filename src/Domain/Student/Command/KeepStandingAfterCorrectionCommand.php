<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Keep the earlier standing after a correction review, with the reviewer's reason. */
final readonly class KeepStandingAfterCorrectionCommand implements Command
{
    public function __construct(
        public EntityId $review,
        public int $version,
        #[\SensitiveParameter] public string $reason,
        public EntityId $operation,
    ) {
    }
}
