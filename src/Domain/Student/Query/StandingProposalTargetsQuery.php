<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Programs or academic levels a standing rule may target. */
final readonly class StandingProposalTargetsQuery implements Query
{
    public function __construct(
        public string $kind,
        public string $search,
        public ?EntityId $after = null,
    ) {
    }
}
