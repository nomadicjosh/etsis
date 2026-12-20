<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Recorded receiving decisions for a receiving program assignment. */
final readonly class InternalTransferPageQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public ?EntityId $after = null,
    ) {
    }
}
