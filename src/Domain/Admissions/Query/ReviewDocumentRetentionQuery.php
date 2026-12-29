<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Check a proposed removal or keep and issue a short-lived proof; changes no document. */
final readonly class ReviewDocumentRetentionQuery implements Query
{
    public function __construct(
        public EntityId $queue,
        public int $version,
        public string $action,
        #[\SensitiveParameter] public string $reason,
        public int $years = 0,
    ) {
    }
}
