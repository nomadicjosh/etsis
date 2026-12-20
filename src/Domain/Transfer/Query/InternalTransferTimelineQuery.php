<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The decision timeline of one received internal award. */
final readonly class InternalTransferTimelineQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public EntityId $award,
        public ?string $cursor = null,
    ) {
    }
}
