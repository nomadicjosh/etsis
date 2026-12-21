<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\BookingPattern;
use Domain\Scheduling\Service\BookingService;

final readonly class BookingSeriesReviewQueryHandler implements QueryHandler
{
    public function __construct(private BookingService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(BookingSeriesReviewQuery|Query $query): array
    {
        /** @var BookingSeriesReviewQuery $query */
        $q = $query;
        return $this->service->review(
            $q->room,
            $q->title,
            new BookingPattern(...$q->pattern),
            $q->category,
            $q->section,
        );
    }
}
