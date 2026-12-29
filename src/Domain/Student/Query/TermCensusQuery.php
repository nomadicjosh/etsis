<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A term's census date, census snapshot status and one page of its recorded census enrollment. */
final readonly class TermCensusQuery implements Query
{
    public function __construct(
        public EntityId $term,
        public int $offset = 0,
    ) {
    }
}
