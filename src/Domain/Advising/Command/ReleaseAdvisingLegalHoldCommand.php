<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Release an active legal hold on a student's advising records. */
final readonly class ReleaseAdvisingLegalHoldCommand implements Command
{
    public function __construct(
        public EntityId $hold,
        public int $version,
        #[\SensitiveParameter] public string $reason,
        public EntityId $operation,
    ) {
    }
}
