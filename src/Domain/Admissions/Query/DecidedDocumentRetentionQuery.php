<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Read back an accepted document retention decision for the staff member who made it. */
final readonly class DecidedDocumentRetentionQuery implements Query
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
