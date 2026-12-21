<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews a hold handoff to another office and issues its ticket. */
final readonly class ReviewRestrictionHandoffQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public EntityId $to,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
