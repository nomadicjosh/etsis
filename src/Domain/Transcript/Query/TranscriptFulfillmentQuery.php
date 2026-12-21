<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A transcript request and its latest prepared document. */
final readonly class TranscriptFulfillmentQuery implements Query
{
    public function __construct(
        public EntityId $request,
    ) {
    }
}
