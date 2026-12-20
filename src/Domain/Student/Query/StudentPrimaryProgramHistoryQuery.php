<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Page a student's primary-program history. */
final readonly class StudentPrimaryProgramHistoryQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public ?string $cursor = null,
    ) {
    }
}
