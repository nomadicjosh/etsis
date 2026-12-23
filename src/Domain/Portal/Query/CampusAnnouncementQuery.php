<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One campus announcement for the signed-in reader. */
final readonly class CampusAnnouncementQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
