<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A transfer award, recorded as reviewed. */
final readonly class TransferAwardQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $award,
    ) {
    }
}
