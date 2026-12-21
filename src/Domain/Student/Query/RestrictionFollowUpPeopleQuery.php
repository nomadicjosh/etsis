<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Staff who may take a hold’s follow-up. */
final readonly class RestrictionFollowUpPeopleQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public string $search,
        public ?EntityId $after = null,
    ) {
    }
}
