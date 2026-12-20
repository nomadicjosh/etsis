<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Searches earned work that may be received. */
final readonly class InternalTransferSearchQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public string $search,
        public ?EntityId $after = null,
    ) {
    }
}
