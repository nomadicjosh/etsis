<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Page a pursuit's status history. */
final readonly class StudentProgramStatusHistoryQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public ?string $cursor = null,
    ) {
    }
}
