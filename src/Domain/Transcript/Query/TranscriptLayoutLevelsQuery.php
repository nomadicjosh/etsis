<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Academic levels a transcript layout can cover. */
final readonly class TranscriptLayoutLevelsQuery implements Query
{
    public function __construct(
        public string $search,
        public ?EntityId $after = null,
    ) {
    }
}
