<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Delete a student's advising records, or keep them longer, exactly as reviewed. */
final readonly class DecideAdvisingRetentionCommand implements Command
{
    public function __construct(
        public EntityId $queue,
        public int $version,
        public string $action,
        #[\SensitiveParameter] public string $reason,
        public EntityId $operation,
        #[\SensitiveParameter] public string $token,
        public int $years = 0,
    ) {
    }
}
