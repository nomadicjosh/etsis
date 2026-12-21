<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisingAvailabilityService;

final readonly class AvailabilitySeriesQueryHandler implements QueryHandler
{
    public function __construct(private AdvisingAvailabilityService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AvailabilitySeriesQuery|Query $query): array
    {
        /** @var AvailabilitySeriesQuery $query */
        $q = $query;
        return $this->service->seriesView($q->host, $q->channel, $q->series);
    }
}
