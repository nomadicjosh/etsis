<?php

declare(strict_types=1);

namespace Domain\Office\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One user's delegation to an office. */
final readonly class OfficeDelegationQuery implements Query
{
    public function __construct(
        public EntityId $office,
        public EntityId $user,
    ) {
    }
}
