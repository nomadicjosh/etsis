<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;

/** One page of open or resolved standing reviews after academic corrections. */
final readonly class StandingCorrectionReviewsQuery implements Query
{
    public function __construct(
        public string $status = 'open',
        public int $offset = 0,
    ) {
    }
}
