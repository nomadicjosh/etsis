<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The signed-in student's registered sections, one page at a time. */
final readonly class RegisteredSectionsQuery implements Query
{
    public function __construct(
        public EntityId $person,
        public ?EntityId $student = null,
        public ?EntityId $after = null,
        public ?EntityId $enrollment = null,
    ) {
    }
}
