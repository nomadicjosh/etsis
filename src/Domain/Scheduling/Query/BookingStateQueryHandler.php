<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\BookingService;

final readonly class BookingStateQueryHandler implements QueryHandler
{
    public function __construct(private BookingService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(BookingStateQuery|Query $query): array
    {
        /** @var BookingStateQuery $query */
        $q = $query;
        return $this->service->state($q->id);
    }
}
