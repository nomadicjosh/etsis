<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Pages report requests. */
final readonly class ReportRequestsQuery implements Query
{
    public function __construct(
        public bool $queue,
        public ?string $status,
        public ?EntityId $after,
    ) {
    }
}
