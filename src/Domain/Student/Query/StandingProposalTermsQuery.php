<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/**
 * List terms a standing proposal can be calculated for.
 */
final readonly class StandingProposalTermsQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public string $search,
        public ?EntityId $after = null,
    ) {
    }
}
