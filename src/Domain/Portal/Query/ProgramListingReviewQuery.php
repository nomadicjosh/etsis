<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Issues a proof for a website listing change; it records nothing. */
final readonly class ProgramListingReviewQuery implements Query
{
    public function __construct(
        public EntityId $program,
        public ?EntityId $catalog,
        public bool $visible,
        public int $expected,
    ) {
    }
}
