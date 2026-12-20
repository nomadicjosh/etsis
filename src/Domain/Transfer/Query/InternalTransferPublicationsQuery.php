<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Published versions of a receiving course. */
final readonly class InternalTransferPublicationsQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public EntityId $course,
        public ?string $cursor = null,
    ) {
    }
}
