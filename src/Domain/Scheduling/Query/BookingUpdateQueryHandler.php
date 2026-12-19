<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\BookingUpdatesService;

/** The service authorizes the owner and reads the booking's current notice. */
final readonly class BookingUpdateQueryHandler implements QueryHandler
{
    public function __construct(private BookingUpdatesService $updates)
    {
    }

    public function handle(BookingUpdateQuery|Query $query): array
    {
        /** @var BookingUpdateQuery $query */
        return $this->updates->detail($query->booking);
    }
}
