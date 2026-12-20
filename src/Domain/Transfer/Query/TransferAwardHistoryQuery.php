<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of a transfer award's corrections. */
final readonly class TransferAwardHistoryQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $award,
        public ?EntityId $after = null,
    ) {
    }
}
