<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Sections with working scores the signed-in student can open. */
final readonly class CourseworkChoicesQuery implements Query
{
    public function __construct(
        public EntityId $person,
        public EntityId $student,
        public ?EntityId $after = null,
    ) {
    }
}
