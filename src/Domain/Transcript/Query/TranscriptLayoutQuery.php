<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One transcript layout; the read is audited. */
final readonly class TranscriptLayoutQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
