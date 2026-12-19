<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\BookingUpdatesService;

/** The service authorizes the owner and reads only the owner bookings. */
final readonly class BookingUpdatesQueryHandler implements QueryHandler
{
    public function __construct(private BookingUpdatesService $updates)
    {
    }

    public function handle(BookingUpdatesQuery|Query $query): array
    {
        /** @var BookingUpdatesQuery $query */
        return $this->updates->page($query->unreadOnly, $query->afterAt, $query->after);
    }
}
