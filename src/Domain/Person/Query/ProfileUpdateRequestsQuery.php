<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of profile update requests for the owner or for staff. */
final readonly class ProfileUpdateRequestsQuery implements Query
{
    public function __construct(
        public ?EntityId $person,
        public bool $staff,
        public bool $finished,
        public ?EntityId $after,
        public ?string $area,
    ) {
    }
}
