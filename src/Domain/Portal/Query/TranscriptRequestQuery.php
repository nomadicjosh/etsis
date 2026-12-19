<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One transcript request for its owner or a transcript manager. */
final readonly class TranscriptRequestQuery implements Query
{
    public function __construct(
        public EntityId $request,
    ) {
    }
}
