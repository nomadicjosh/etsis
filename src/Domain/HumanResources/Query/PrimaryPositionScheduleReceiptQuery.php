<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Read back an accepted primary position schedule. */
final readonly class PrimaryPositionScheduleReceiptQuery implements Query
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
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
