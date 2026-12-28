<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The accepted retention decision for an operation, for the same staff member. */
final readonly class DecidedAdvisingRetentionQuery implements Query
{
    public function __construct(
        public EntityId $queue,
        public int $version,
        public string $action,
        #[\SensitiveParameter] public string $reason,
        public EntityId $operation,
        public int $years = 0,
    ) {
    }
}
