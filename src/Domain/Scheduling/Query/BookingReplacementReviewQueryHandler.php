<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\BookingService;
use Domain\Scheduling\TimeSlot;

final readonly class BookingReplacementReviewQueryHandler implements QueryHandler
{
    public function __construct(private BookingService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(BookingReplacementReviewQuery|Query $query): array
    {
        /** @var BookingReplacementReviewQuery $query */
        $q = $query;
        return $this->service->reviewReplacement(
            $q->id,
            $q->occurrence,
            $q->room,
            new TimeSlot($q->startsAt, $q->endsAt),
            $q->version,
        );
    }
}
