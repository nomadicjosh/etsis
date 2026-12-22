<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Account roles a campus content editor may target. */
final readonly class CampusContentAudienceRolesQuery implements Query
{
    public function __construct(
        public string $search,
        public ?EntityId $after = null,
    ) {
    }
}
