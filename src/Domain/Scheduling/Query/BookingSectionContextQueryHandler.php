<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\BookingService;

final readonly class BookingSectionContextQueryHandler implements QueryHandler
{
    public function __construct(private BookingService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(BookingSectionContextQuery|Query $query): array
    {
        /** @var BookingSectionContextQuery $query */
        $q = $query;
        return $this->service->sectionContext($q->id);
    }
}
