<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The publication this actor recorded, or null; the read is audited. */
final readonly class GraduatePolicyReceiptQuery implements Query
{
    public function __construct(
        public EntityId $publication,
    ) {
    }
}
