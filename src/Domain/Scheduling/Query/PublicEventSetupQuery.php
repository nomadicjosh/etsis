<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The public event for an approved booking. */
final readonly class PublicEventSetupQuery implements Query
{
    public function __construct(
        public EntityId $booking,
    ) {
    }
}
