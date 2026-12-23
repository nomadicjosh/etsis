<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The signed-in reader's campus announcements. */
final readonly class CampusAnnouncementsQuery implements Query
{
    public function __construct(
        public bool $unreadOnly = true,
        public ?EntityId $after = null,
    ) {
    }
}
