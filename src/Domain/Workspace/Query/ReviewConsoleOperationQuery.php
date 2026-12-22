<?php

declare(strict_types=1);

namespace Domain\Workspace\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews a console operation and seals its proof; nothing is recorded. */
final readonly class ReviewConsoleOperationQuery implements Query
{
    public function __construct(
        public string $action,
        #[\SensitiveParameter] public string $reason,
        public int $retryAfter,
        public ?EntityId $previous = null,
    ) {
    }

    public function __debugInfo(): array
    {
        return array_merge(get_object_vars($this), ['reason' => '[redacted]']);
    }
}
