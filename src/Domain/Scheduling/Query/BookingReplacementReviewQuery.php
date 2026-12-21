<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use DateTimeImmutable;
use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review moving one meeting of a booking. */
final readonly class BookingReplacementReviewQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public EntityId $occurrence,
        public ?EntityId $room,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
        public int $version,
    ) {
    }
}
