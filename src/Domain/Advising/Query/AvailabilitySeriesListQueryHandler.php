<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisingAvailabilityService;

final readonly class AvailabilitySeriesListQueryHandler implements QueryHandler
{
    public function __construct(private AdvisingAvailabilityService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AvailabilitySeriesListQuery|Query $query): array
    {
        /** @var AvailabilitySeriesListQuery $query */
        $q = $query;
        return $this->service->seriesList($q->host, $q->channel, $q->after);
    }
}
