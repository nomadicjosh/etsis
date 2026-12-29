<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Remove a person's uploaded documents past retention, or keep them longer, exactly as reviewed. */
final readonly class DecideDocumentRetentionCommand implements Command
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
