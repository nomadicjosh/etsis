<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Transcript requests awaiting transcript managers. */
final readonly class TranscriptRequestQueueQuery implements Query
{
    public function __construct(
        public ?EntityId $after = null,
    ) {
    }
}
