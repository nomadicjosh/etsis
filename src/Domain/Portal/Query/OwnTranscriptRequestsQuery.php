<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The signed-in member's transcript requests, one page at a time. */
final readonly class OwnTranscriptRequestsQuery implements Query
{
    public function __construct(
        public ?EntityId $after = null,
    ) {
    }
}
