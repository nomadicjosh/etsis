<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** People eligible to advise students. */
final readonly class AdvisorCandidatesQuery implements Query
{
    public function __construct(
        public string $search,
        public ?EntityId $after,
    ) {
    }
}
