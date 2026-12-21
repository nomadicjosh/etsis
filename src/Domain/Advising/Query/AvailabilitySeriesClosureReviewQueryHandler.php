<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisingAvailabilityService;

final readonly class AvailabilitySeriesClosureReviewQueryHandler implements QueryHandler
{
    public function __construct(private AdvisingAvailabilityService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AvailabilitySeriesClosureReviewQuery|Query $query): array
    {
        /** @var AvailabilitySeriesClosureReviewQuery $query */
        $q = $query;
        return $this->service->reviewSeriesClose($q->host, $q->channel, $q->series, $q->reason);
    }
}
