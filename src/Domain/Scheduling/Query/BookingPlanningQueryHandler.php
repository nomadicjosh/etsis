<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\BookingService;

final readonly class BookingPlanningQueryHandler implements QueryHandler
{
    public function __construct(private BookingService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(BookingPlanningQuery|Query $query): array
    {
        /** @var BookingPlanningQuery $query */
        $q = $query;
        return $this->service->planningContext();
    }
}
