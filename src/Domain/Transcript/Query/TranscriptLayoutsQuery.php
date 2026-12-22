<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of transcript layouts. */
final readonly class TranscriptLayoutsQuery implements Query
{
    public function __construct(
        public ?EntityId $after = null,
    ) {
    }
}
