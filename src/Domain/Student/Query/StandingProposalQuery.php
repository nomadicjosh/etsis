<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/**
 * Calculate a standing proposal and seal its proof; records nothing.
 */
final readonly class StandingProposalQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public ?EntityId $term = null,
        public ?EntityId $load = null,
    ) {
    }
}
