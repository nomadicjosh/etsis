<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;

/** One page of terms with their census dates, newest first, optionally filtered by term code. */
final readonly class CensusTermsQuery implements Query
{
    public function __construct(
        public string $search = '',
        public int $offset = 0,
    ) {
    }
}
