<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One campus content item for its editors. */
final readonly class CampusContentQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
