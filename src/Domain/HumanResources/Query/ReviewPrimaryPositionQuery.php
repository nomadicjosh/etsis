<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review a primary position change. */
final readonly class ReviewPrimaryPositionQuery implements Query
{
    public function __construct(
        public EntityId $employee,
        public EntityId $operation,
        public int $version,
        public ?EntityId $position,
        public ?int $positionVersion,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
