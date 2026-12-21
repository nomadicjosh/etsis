<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The assignment of one transcript request. */
final readonly class TranscriptWorkAssignmentQuery implements Query
{
    public function __construct(
        public EntityId $request,
    ) {
    }
}
