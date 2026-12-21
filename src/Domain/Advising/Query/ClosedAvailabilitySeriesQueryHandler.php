<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisingAvailabilityService;

final readonly class ClosedAvailabilitySeriesQueryHandler implements QueryHandler
{
    public function __construct(private AdvisingAvailabilityService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(ClosedAvailabilitySeriesQuery|Query $query): array
    {
        /** @var ClosedAvailabilitySeriesQuery $query */
        $q = $query;
        return $this->service->seriesClosed(
            $q->host,
            $q->channel,
            $q->id,
            $q->version,
            $q->windows,
            $q->reason,
            $q->revision,
            $q->token,
        );
    }
}
