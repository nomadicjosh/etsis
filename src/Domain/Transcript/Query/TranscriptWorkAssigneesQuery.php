<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Colleagues eligible to take transcript work. */
final readonly class TranscriptWorkAssigneesQuery implements Query
{
    public function __construct(
        public string $search = '',
        public ?EntityId $after = null,
    ) {
    }
}
