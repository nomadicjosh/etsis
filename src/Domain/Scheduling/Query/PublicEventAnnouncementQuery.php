<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Editable announcement text for a public event. */
final readonly class PublicEventAnnouncementQuery implements Query
{
    public function __construct(
        public EntityId $booking,
    ) {
    }
}
