<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Institutional courses a transfer award may accept. */
final readonly class TransferCourseSearchQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $award,
        public string $search,
        public ?EntityId $after = null,
    ) {
    }
}
