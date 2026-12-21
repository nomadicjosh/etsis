<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review a recurring booking request. */
final readonly class BookingSeriesReviewQuery implements Query
{
    public function __construct(
        public ?EntityId $room,
        public string $title,
        public array $pattern,
        public ?EntityId $category,
        public ?EntityId $section,
    ) {
    }
}
