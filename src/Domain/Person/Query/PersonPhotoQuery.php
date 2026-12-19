<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The photo state the owner or staff member may see. */
final readonly class PersonPhotoQuery implements Query
{
    public function __construct(
        public ?EntityId $person,
        public bool $staff,
    ) {
    }
}
