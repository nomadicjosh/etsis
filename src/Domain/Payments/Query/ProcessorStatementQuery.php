<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One working processor statement. */
final readonly class ProcessorStatementQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public int $offset = 0,
    ) {
    }
}
