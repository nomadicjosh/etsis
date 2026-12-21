<?php

declare(strict_types=1);

namespace Domain\Graduation\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The audited receipt of one ceremony group. */
final readonly class GraduationGroupReceiptQuery implements Query
{
    public function __construct(
        public EntityId $reference,
    ) {
    }
}
