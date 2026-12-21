<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\BookingCalendarService;

final readonly class BookingCalendarContextQueryHandler implements QueryHandler
{
    public function __construct(private BookingCalendarService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(BookingCalendarContextQuery|Query $query): array
    {
        /** @var BookingCalendarContextQuery $query */
        $q = $query;
        return $this->service->context();
    }
}
