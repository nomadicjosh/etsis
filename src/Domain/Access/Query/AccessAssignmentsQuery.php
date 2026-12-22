<?php

declare(strict_types=1);

namespace Domain\Access\Query;

use Codefy\QueryBus\Query;
use Domain\Access\Enum\GrantKind;
use Domain\Shared\ValueObject\EntityId;

final readonly class AccessAssignmentsQuery implements Query
{
    public function __construct(
        public GrantKind $kind,
        public EntityId $subject,
        public ?EntityId $after,
        public int $limit,
    ) {
    }
}
