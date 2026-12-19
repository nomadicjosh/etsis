<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Current registrations a student may include in a drop plan. */
final readonly class CourseDropChoicesQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public bool $byStaff,
        public string $search = '',
        public ?EntityId $after = null,
    ) {
    }
}
