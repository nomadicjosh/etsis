<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One of the signed-in owner's booking updates. */
final readonly class BookingUpdateQuery implements Query
{
    public function __construct(public EntityId $booking)
    {
    }
}
