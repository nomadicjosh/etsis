<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The recorded section change this actor confirmed. */
final readonly class SectionChangeReceiptQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $operation,
        public bool $byStaff,
    ) {
    }
}
