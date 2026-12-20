<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of a transfer award's accepted-course decisions. */
final readonly class TransferCourseHistoryQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $award,
        public ?string $cursor = null,
    ) {
    }
}
