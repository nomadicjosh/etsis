<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One record's pursuit decisions, one page at a time. */
final readonly class WorkPursuitHistoryQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $credit,
        public ?string $cursor = null,
    ) {
    }
}
