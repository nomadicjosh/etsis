<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Institutionally earned work that may be received into a program assignment. */
final readonly class InternalTransferCandidatesQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public ?EntityId $after = null,
    ) {
    }
}
