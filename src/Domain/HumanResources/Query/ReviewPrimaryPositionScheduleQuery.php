<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review a scheduled primary position change. */
final readonly class ReviewPrimaryPositionScheduleQuery implements Query
{
    public function __construct(
        public EntityId $employee,
        public EntityId $operation,
        public int $version,
        public string $action,
        public ?EntityId $position,
        public ?int $positionVersion,
        public ?string $effectiveOn,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
