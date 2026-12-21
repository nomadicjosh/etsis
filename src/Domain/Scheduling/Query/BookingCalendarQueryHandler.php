<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\BookingCalendarService;

final readonly class BookingCalendarQueryHandler implements QueryHandler
{
    public function __construct(private BookingCalendarService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(BookingCalendarQuery|Query $query): array
    {
        /** @var BookingCalendarQuery $query */
        $q = $query;
        return $this->service->timetable($q->date, $q->building, $q->search, $q->view, $q->category, $q->location);
    }
}
