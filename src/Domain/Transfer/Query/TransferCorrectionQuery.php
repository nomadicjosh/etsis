<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The requesting registrar's original transfer correction. */
final readonly class TransferCorrectionQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $award,
        public EntityId $operation,
    ) {
    }
}
